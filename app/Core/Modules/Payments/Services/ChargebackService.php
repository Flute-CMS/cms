<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Services;

use Cycle\Database\Driver\DriverInterface;
use DateTimeImmutable;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\PaymentChargeback;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserBlock;
use Flute\Core\Events\UserBlockChangedEvent;
use Flute\Core\Modules\Payments\Enums\PaymentReversalType;
use Flute\Core\Modules\Payments\Events\PaymentDisputeOpenedEvent;
use Flute\Core\Modules\Payments\Events\PaymentDisputeResolvedEvent;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Exceptions\WalletException;
use Flute\Core\Modules\Payments\Reversals\PaymentReversal;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Services\BalanceHistoryMeta;
use LogicException;
use Throwable;

/**
 * Bank disputes / chargebacks and the purchase block they leave behind.
 *
 * Lifecycle per invoice (one {@see PaymentChargeback} row):
 * - `dispute_opened` — flag + admin notice. Debits right away only when
 *   `lk.dispute_debit_on_open` is on; otherwise the money waits for the outcome.
 * - `dispute_lost`   — final chargeback: debits what is left of the invoice's credit
 *   (if not debited yet), blocks purchases only when that left a debt, optional ban.
 * - `dispute_won`    — gives back a debit taken on open and lifts the block (not a ban).
 * {@see markChargeback()} is the "lost" shortcut used by the admin action and old drivers.
 */
final class ChargebackService
{
    /** The auto-ban of the dispute being handled: announced once the transaction commits. */
    private bool $bannedNow = false;

    public const SOURCE = 'chargeback';

    public static function isPurchaseBlocked(int $userId): bool
    {
        return (
            db()->select()->from('payment_chargebacks')->where('user_id', $userId)->where('resolved_at', null)->count()
            > 0
        );
    }

    /** @throws WalletException */
    public static function assertCanSpend(int $userId): void
    {
        if (self::isPurchaseBlocked($userId)) {
            throw WalletException::purchasesBlocked();
        }
    }

    /**
     * Final chargeback without a PSP event id (admin action, legacy callers).
     * Idempotent: a second call for the same invoice changes nothing.
     *
     * @throws PaymentException unknown or unpaid invoice
     */
    public function markChargeback(string $transactionId, string $reason = '', ?User $actor = null): PaymentChargeback
    {
        if (trim($transactionId) === '') {
            throw new PaymentException('Cannot charge back an invoice without a transaction id');
        }

        $invoice = PaymentInvoice::findOne(['transactionId' => trim($transactionId)]);
        // A dispute won since the last press reopens the invoice to a new chargeback; a double press stays one.
        $round = $invoice instanceof PaymentInvoice
            ? db()
                ->select()
                ->from('payment_reversals')
                ->where('invoice_id', $invoice->id)
                ->where('type', PaymentReversalType::DisputeWon->value)
                ->count()
            : 0;

        $this->handleDispute(
            new PaymentReversal(
                PaymentReversalType::DisputeLost,
                $transactionId,
                $round > 0 ? 'manual:lost:' . $round : 'manual:lost',
                reason: $reason,
            ),
            $actor,
        );

        $row = $invoice instanceof PaymentInvoice ? PaymentChargeback::findOne(['invoice_id' => $invoice->id]) : null;
        if (!$row instanceof PaymentChargeback) {
            throw new PaymentException("Chargeback wasn't recorded");
        }

        return $row;
    }

    /**
     * Apply a dispute event. Idempotent per (invoice, gateway event id).
     *
     * @throws PaymentException unknown/unpaid invoice or another gateway's invoice
     *
     * @return bool false when this event was already applied (duplicate delivery)
     */
    public function handleDispute(PaymentReversal $event, ?User $actor = null, ?string $expectedGateway = null): bool
    {
        if ($event->type === PaymentReversalType::Refund) {
            throw new PaymentException('Refunds go through RefundService');
        }

        $database = db();
        // The events, notices and the block event below must follow a durable commit; inside someone else's
        // transaction ours would only be a savepoint.
        if ($database->getDriver()->getTransactionLevel() > 0) {
            throw new LogicException('A dispute must not be applied inside another database transaction');
        }

        // Read committed: the balance row locked after a wait is never "changed since last read".
        $database->begin(DriverInterface::ISOLATION_READ_COMMITTED);

        try {
            $invoice = ReversalLedger::lockPaidInvoice($event->transactionId, $expectedGateway);

            if (ReversalLedger::isDuplicate($invoice['id'], $event->gatewayEventId)) {
                $database->rollback();

                return false;
            }

            $user = User::findByPK($invoice['user_id']);
            if (!$user instanceof User) {
                throw new PaymentException('Invoice user was not found');
            }

            $row = PaymentChargeback::findOne(['invoice_id' => $invoice['id']]) ?? $this->newRow($invoice, $user);
            $row->reason = mb_substr($event->reason !== '' ? $event->reason : $row->reason, 0, 255);

            $delta = match ($event->type) {
                PaymentReversalType::DisputeOpened => $this->opened($row, $user, $event, $actor, $invoice),
                PaymentReversalType::DisputeLost => $this->lost($row, $user, $event, $actor, $invoice),
                default => $this->won($row, $user, $event),
            };
            $row->saveOrFail();

            $record = ReversalLedger::record(
                $invoice,
                $event->type->value,
                $event->gatewayEventId,
                $delta,
                null,
                $event->reason,
                $actor,
            );

            $opened = $event->type === PaymentReversalType::DisputeOpened;
            $won = $event->type === PaymentReversalType::DisputeWon;
            ReversalLedger::enroll(
                $opened ? PaymentDisputeOpenedEvent::NAME : PaymentDisputeResolvedEvent::NAME,
                $record,
                $user,
                $opened ? [] : ['won' => $won],
            );

            $balanceAfter = self::balanceOf($user->id);
            app(AuditLogService::class)->record(
                'payment.' . $event->type->value,
                'payment.invoice',
                $event->transactionId,
                [
                    'invoice_id' => $invoice['id'],
                    'user_id' => $user->id,
                    'event_id' => $event->gatewayEventId,
                    'balance_delta' => $delta,
                    'balance_after' => $balanceAfter,
                    'status' => $row->status,
                    'purchases_blocked' => $row->resolvedAt === null,
                    'banned' => $row->banned,
                    'reason' => $row->reason,
                ],
                $actor,
            );

            $database->commit();
        } catch (Throwable $e) {
            $database->rollback();
            $this->bannedNow = false;

            throw $e;
        }

        if ($opened) {
            ReversalLedger::announce(
                new PaymentDisputeOpenedEvent($record->invoice, $user, $record->id),
                PaymentDisputeOpenedEvent::NAME,
            );
        } else {
            ReversalLedger::announce(
                new PaymentDisputeResolvedEvent($record->invoice, $user, $won, $record->id),
                PaymentDisputeResolvedEvent::NAME,
            );
        }

        WalletLedger::announce($user);
        if ($this->bannedNow) {
            $this->bannedNow = false;
            UserBlockChangedEvent::announce($user, true);
        }
        self::notifyAdmins($user, $event, abs($delta) > 0 ? abs($delta) : $row->amount, $row->resolvedAt === null);

        return true;
    }

    /** Resolve every open chargeback of the user: purchases are allowed again. Returns rows resolved. */
    public function unblock(User $user, ?User $actor = null): int
    {
        $resolved = 0;

        foreach (PaymentChargeback::findAll(['user_id' => $user->id, 'resolvedAt' => null]) as $chargeback) {
            $chargeback->resolvedAt = new DateTimeImmutable();
            $chargeback->resolvedBy = $actor;
            $chargeback->saveOrFail();
            $resolved++;
        }

        if ($resolved > 0) {
            app(AuditLogService::class)->record(
                'payment.purchases_unblocked',
                'user',
                $user->id,
                [
                    'resolved' => $resolved,
                ],
                $actor,
            );
        }

        return $resolved;
    }

    /**
     * Called after a top-up commits: once the balance is back at zero or above, the
     * debt is settled and the purchase block lifts itself (audit + in-app notice). A
     * chargeback ban is a moderation decision and stays. Never throws — the money is
     * already committed when this runs.
     */
    public static function settleIfRepaid(User $user): void
    {
        try {
            if (!self::isPurchaseBlocked($user->id) || WalletLedger::minor(self::balanceOf($user->id)) < 0) {
                return;
            }

            $resolved = 0;
            foreach (PaymentChargeback::findAll(['user_id' => $user->id, 'resolvedAt' => null]) as $chargeback) {
                $chargeback->resolvedAt = new DateTimeImmutable();
                $chargeback->saveOrFail();
                $resolved++;
            }

            app(AuditLogService::class)->record('payment.purchases_auto_unblocked', 'user', $user->id, [
                'resolved' => $resolved,
                'reason' => 'auto-unblocked after settlement',
            ]);

            notify('core.purchases_unblocked', $user);
        } catch (Throwable $e) {
            logs()->error('Chargeback settlement check failed: ' . $e->getMessage());
        }
    }

    private function newRow(array $invoice, User $user): PaymentChargeback
    {
        $row = new PaymentChargeback();
        $row->user = $user;
        $row->invoice = PaymentInvoice::findByPK($invoice['id']);
        $row->amount = 0.0;
        $row->status = PaymentChargeback::STATUS_OPENED;
        $row->resolvedAt = new DateTimeImmutable();

        return $row;
    }

    /** @return float balance delta */
    private function opened(
        PaymentChargeback $row,
        User $user,
        PaymentReversal $event,
        ?User $actor,
        array $invoice,
    ): float {
        $row->status = PaymentChargeback::STATUS_OPENED;

        return (bool) config('lk.dispute_debit_on_open', false)
            ? $this->debit($row, $user, $event, $actor, $invoice)
            : 0.0;
    }

    private function lost(
        PaymentChargeback $row,
        User $user,
        PaymentReversal $event,
        ?User $actor,
        array $invoice,
    ): float {
        $row->status = PaymentChargeback::STATUS_LOST;

        return $this->debit($row, $user, $event, $actor, $invoice);
    }

    private function won(PaymentChargeback $row, User $user, PaymentReversal $event): float
    {
        $row->status = PaymentChargeback::STATUS_WON;
        $delta = 0.0;

        if ($row->debited && $row->amount > 0) {
            WalletLedger::apply(
                $user,
                $row->amount,
                BalanceHistory::TYPE_CHARGEBACK,
                self::SOURCE,
                __('wallet.history.dispute_won', [':tx' => $event->transactionId]),
                BalanceHistoryMeta::make()->invoiceId($row->invoice->id),
            );
            $delta = $row->amount;
        }

        $row->debited = false;
        $row->resolvedAt ??= new DateTimeImmutable();

        return $delta;
    }

    /** Take back what is left of the invoice's credit (once); block only if that leaves a debt. */
    private function debit(
        PaymentChargeback $row,
        User $user,
        PaymentReversal $event,
        ?User $actor,
        array $invoice,
    ): float {
        if ($row->debited) {
            return 0.0;
        }

        $amount = ReversalLedger::remainingCredit($invoice);

        $after = WalletLedger::apply(
            $user,
            -$amount,
            BalanceHistory::TYPE_CHARGEBACK,
            self::SOURCE,
            __('wallet.history.chargeback', [':tx' => $event->transactionId]),
            BalanceHistoryMeta::make()->invoiceId($invoice['id']),
            true,
        );

        $row->amount = $amount;
        $row->debited = true;
        // Only a debt blocks purchases: a debit that left the balance >= 0 keeps the row resolved.
        $row->resolvedAt = WalletLedger::minor($after) < 0 ? null : $row->resolvedAt ?? new DateTimeImmutable();

        if (!$row->banned && (bool) config('lk.chargeback_auto_ban', false)) {
            $row->banned = true;
            $block = new UserBlock();
            $block->user = $user;
            $block->blockedBy = $actor ?? $user;
            $block->reason = __('wallet.chargeback.ban_reason', [':tx' => $event->transactionId]);
            $block->saveOrFail();
            $this->bannedNow = true;
        }

        return -$amount;
    }

    /** In-app notice to everyone who manages payments (admin.payments / admin.boss). Never throws. */
    private static function notifyAdmins(User $user, PaymentReversal $event, float $amount, bool $blocked): void
    {
        try {
            $rows = db()
                ->select('ur.user_id')
                ->distinct()
                ->from('user_roles AS ur')
                ->innerJoin('role_permissions', 'rp')
                ->on('rp.role_id', 'ur.role_id')
                ->innerJoin('permissions', 'p')
                ->on('p.id', 'rp.permission_id')
                ->where('p.name', 'IN', new \Cycle\Database\Injection\Parameter(['admin.payments', 'admin.boss']))
                ->fetchAll();

            $key = match ($event->type) {
                PaymentReversalType::DisputeOpened => 'wallet.chargeback.admin_opened',
                PaymentReversalType::DisputeWon => 'wallet.chargeback.admin_won',
                default => $blocked ? 'wallet.chargeback.admin_blocked' : 'wallet.chargeback.admin_recorded',
            };

            notification()->insertTextNotificationsForUserIds(
                array_map(static fn(array $r): int => (int) $r['user_id'], $rows),
                __('wallet.chargeback.admin_title', [':name' => $user->name]),
                __($key, [
                    ':tx' => $event->transactionId,
                    ':amount' => number_format($amount, 2, '.', ' ') . ' ' . config('lk.currency_view', ''),
                ]),
                'sl.linear.undo-left',
                '/admin/payment/chargebacks',
            );
        } catch (Throwable $e) {
            logs()->warning('Chargeback admin notification failed: ' . $e->getMessage());
        }
    }

    private static function balanceOf(int $userId): float
    {
        return (float) db()->select('balance')->from('users')->where('id', $userId)->run()->fetchColumn();
    }
}
