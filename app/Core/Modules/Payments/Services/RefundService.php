<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Services;

use Cycle\Database\Driver\DriverInterface;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\PaymentChargeback;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Enums\PaymentReversalType;
use Flute\Core\Modules\Payments\Events\PaymentRefundedEvent;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Reversals\PaymentReversal;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Services\BalanceHistoryMeta;
use LogicException;
use Throwable;

/**
 * Merchant refund of a paid invoice, full or partial: takes back the same share of the credit; the last refund takes the rest.
 * Does not block purchases or ban the user; disputes do that.
 */
final class RefundService
{
    public const SOURCE = 'refund';

    /**
     * Whether the signed-in staff member may refund the invoice by hand (admin form, assistant): their own only as a
     * boss (the setup wizard's test payment), anyone else's within their rank. A verified gateway event needs no actor.
     */
    public static function permits(PaymentInvoice $invoice): bool
    {
        return $invoice->user->id === user()->getCurrentUser()?->id
            ? user()->can('admin.boss')
            : user()->canAdjustBalanceOf($invoice->user);
    }

    /**
     * @throws PaymentException unknown/unpaid invoice, wrong gateway or currency, over-refund, charged back
     *
     * @return bool false when this event was already applied (duplicate delivery)
     */
    public function refund(PaymentReversal $reversal, ?User $actor = null, ?string $expectedGateway = null): bool
    {
        if ($reversal->type !== PaymentReversalType::Refund) {
            throw new PaymentException('Not a refund event');
        }

        $database = db();

        // The notice and the balance announcement below must follow a durable commit;
        // inside someone else's transaction ours would only be a savepoint.
        if ($database->getDriver()->getTransactionLevel() > 0) {
            throw new LogicException('A refund must not run inside another database transaction');
        }

        // Read committed: the balance row locked after a wait is never "changed since last read".
        $database->begin(DriverInterface::ISOLATION_READ_COMMITTED);

        try {
            $invoice = ReversalLedger::lockPaidInvoice($reversal->transactionId, $expectedGateway);

            if (ReversalLedger::isDuplicate($invoice['id'], $reversal->gatewayEventId)) {
                $database->rollback();

                return false;
            }

            if (
                $reversal->currency !== null
                && $invoice['currency'] !== null
                && strtoupper($reversal->currency) !== $invoice['currency']
            ) {
                throw new PaymentException('Refund currency does not match the invoice currency');
            }

            $dispute = PaymentChargeback::findOne(['invoice_id' => $invoice['id'], 'debited' => true]);
            if ($dispute instanceof PaymentChargeback && $dispute->status !== PaymentChargeback::STATUS_OPENED) {
                throw new PaymentException('The invoice was already taken back by a chargeback');
            }

            // Every amount below is in the invoice currency's own minor units.
            $places = ReversalLedger::places($invoice['currency']);
            $refunded = ReversalLedger::refundedMinor($invoice['id'], $places);
            $left = $invoice['paid_minor'] - $refunded;
            $asked = $reversal->amountMinor;
            if ($asked !== null) {
                $from = $reversal->places ?? Minor::PLACES;
                $asked = ReversalLedger::rescale($asked, $from, $places);
                // No finer than the currency's minor unit (no 0.50 JPY).
                if (ReversalLedger::rescale($asked, $places, $from) !== $reversal->amountMinor) {
                    throw new PaymentException('Refund is more precise than the invoice currency allows');
                }
            }
            // A running total becomes a delta here, under the invoice lock: two totals
            // arriving at once cannot both be applied in full.
            $requested = $reversal->cumulative ? (int) $asked - $refunded : $asked ?? $left;

            if ($reversal->cumulative && $requested <= 0) {
                $database->rollback();

                return false;
            }

            if ($requested <= 0 || $requested > $left) {
                throw new PaymentException('Refund exceeds the amount left on the invoice');
            }

            // The same share of the credit as of the payment; the last refund takes what is left.
            // An open dispute already holds the credit: the refund comes out of what winning it would give back.
            $held = $dispute instanceof PaymentChargeback ? Minor::of($dispute->amount) : null;
            $remaining = $held ?? ReversalLedger::remainingMinor($invoice);
            $share = $requested === $left
                ? $remaining
                : min($remaining, Minor::share(
                    ReversalLedger::creditedMinor($invoice),
                    $requested,
                    $invoice['paid_minor'],
                ));

            if ($dispute instanceof PaymentChargeback) {
                $dispute->amount = Minor::major($remaining - $share);
                $dispute->saveOrFail();
            }

            $debit = $dispute instanceof PaymentChargeback ? 0.0 : Minor::major($share);

            $user = User::findByPK($invoice['user_id']);
            $balance = null;
            if ($debit > 0 && $user instanceof User) {
                $balance = WalletLedger::apply(
                    $user,
                    -$debit,
                    BalanceHistory::TYPE_REFUND,
                    self::SOURCE,
                    __('wallet.history.refund', [':tx' => $reversal->transactionId]),
                    BalanceHistoryMeta::make()->invoiceId($invoice['id']),
                    true,
                );
            }

            $record = ReversalLedger::record(
                $invoice,
                PaymentReversalType::Refund->value,
                $reversal->gatewayEventId,
                -$debit,
                $requested,
                $reversal->reason,
                $actor,
                $places,
            );

            if ($user instanceof User) {
                ReversalLedger::enroll(PaymentRefundedEvent::NAME, $record, $user, [
                    'balance_debited' => $debit,
                    'full' => $requested === $left,
                ]);
            }

            app(AuditLogService::class)->record(
                'payment.invoice.refunded',
                'payment.invoice',
                $reversal->transactionId,
                [
                    'invoice_id' => $invoice['id'],
                    'user_id' => $invoice['user_id'],
                    'event_id' => $reversal->gatewayEventId,
                    'refunded_minor' => $requested,
                    'refunded_total_minor' => $refunded + $requested,
                    'paid_minor' => $invoice['paid_minor'],
                    'places' => $places,
                    'debited' => $debit,
                    'balance_after' => $balance,
                ],
                $actor,
            );

            $database->commit();
        } catch (Throwable $e) {
            $database->rollback();

            throw $e;
        }

        if ($user instanceof User) {
            ReversalLedger::announce(
                new PaymentRefundedEvent($record->invoice, $user, $debit, $requested === $left, $record->id),
                PaymentRefundedEvent::NAME,
            );

            try {
                notify('core.payment_refunded', $user, [
                    'amount' =>
                        ReversalLedger::shown($requested, $places)
                            . ' '
                            . ( $invoice['currency'] ?? config('lk.currency_view', '') ),
                    'transaction_id' => $reversal->transactionId,
                ]);
            } catch (Throwable $e) {
                logs()->error('Notification [core.payment_refunded] failed: ' . $e->getMessage());
            }
            WalletLedger::announce($user);
        }

        return true;
    }
}
