<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Processors;

use Cycle\Database\DatabaseInterface;
use Cycle\Database\Driver\DriverInterface;
use DateTimeImmutable;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\PromoCodeUsage;
use Flute\Core\Modules\Payments\Events\PaymentSuccessEvent;
use Flute\Core\Modules\Payments\Exceptions\InvoiceAlreadyPaidException;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Exceptions\PaymentPromoException;
use Flute\Core\Modules\Payments\Exceptions\RetryLater;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Core\Modules\Payments\Gateway\PaymentMethods;
use Flute\Core\Modules\Payments\Services\ChargebackService;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Flute\Core\Modules\Payments\Services\Minor;
use Flute\Core\Modules\Payments\Services\WalletLedger;
use Flute\Core\Queue\Jobs\DispatchDomainEventJob;
use Flute\Core\Queue\OutboxService;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Services\BalanceHistoryMeta;
use InvalidArgumentException;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Throwable;

/**
 * Credits a verified invoice within one DB transaction (double-spend safe); the promo bonus is supplied by the caller.
 */
class PaymentCreditor
{
    /** `additional` key: the amount the gateway confirmed (invoice currency, its own decimals), the refund ceiling. */
    public const GATEWAY_PAID = 'gateway_paid';

    protected EventDispatcher $dispatcher;

    protected AmountVerifier $amountVerifier;

    public function __construct(EventDispatcher $eventDispatcher, AmountVerifier $amountVerifier)
    {
        $this->dispatcher = $eventDispatcher;
        $this->amountVerifier = $amountVerifier;
    }

    /**
     * @param callable $promoBonusCalculator fn(array $promoData, float $amount): float
     * @param bool $skipAmountVerification Admin-confirmed manual credit skips gateway amount check
     * @param string|null $expectedGateway Adapter whose webhook verified the payment; must own the invoice
     * @param string|null $paidCurrency Currency reported by the gateway, when the driver exposes one
     * @param string|null $manualAmount What staff saw arrive, in the invoice currency: required to credit an
     *                                  open-amount invoice by hand (its own sums are only the payer's hint)
     * @param string|null $paidVia the payment method the gateway confirmed
     *
     * @throws PaymentException
     */
    public function credit(
        string $transactionId,
        ?float $verifyAmount,
        callable $promoBonusCalculator,
        bool $skipAmountVerification = false,
        ?string $expectedGateway = null,
        ?string $paidCurrency = null,
        ?string $manualAmount = null,
        ?string $paidVia = null,
    ): void {
        $transactionId = trim($transactionId);

        // An empty id would match any row with an empty transactionId: fail before the transaction opens.
        if ($transactionId === '') {
            throw new PaymentException('Cannot credit an invoice without a transaction id');
        }

        $database = db();
        $invoice = null;
        $statusBefore = null;
        $amountsBefore = null;
        $additionalBefore = null;

        // Read committed: the balance row locked after a wait is never "changed since last read".
        $database->begin(DriverInterface::ISOLATION_READ_COMMITTED);

        try {
            $invoice = PaymentInvoice::query()->forUpdate()->where(['transactionId' => $transactionId])->fetchOne();

            if (!$invoice instanceof PaymentInvoice) {
                throw new PaymentException("Invoice wasn't found");
            }

            if ($invoice->isPaid) {
                throw new InvoiceAlreadyPaidException('Invoice is already paid');
            }

            // A signature valid for gateway A must not credit an invoice issued for gateway B.
            if ($expectedGateway !== null && $invoice->gateway !== $expectedGateway) {
                logs()->warning('payments.gateway_mismatch', [
                    'transaction_id' => $transactionId,
                    'invoice_gateway' => $invoice->gateway,
                    'callback_gateway' => $expectedGateway,
                ]);

                throw new PaymentException('Invoice does not belong to this gateway');
            }

            $invoiceCurrency = $invoice->currency?->code;
            if (
                $paidCurrency !== null
                && $paidCurrency !== ''
                && $invoiceCurrency !== null
                && strcasecmp($paidCurrency, $invoiceCurrency) !== 0
            ) {
                logs()->warning('payments.currency_mismatch', [
                    'transaction_id' => $transactionId,
                    'invoice_currency' => $invoiceCurrency,
                    'paid_currency' => $paidCurrency,
                ]);

                throw new PaymentException('Payment currency does not match the invoice');
            }

            // An invoice without a currency cannot be checked by currency: the amount alone decides here.
            if ($paidCurrency !== null && $paidCurrency !== '' && $invoiceCurrency === null) {
                logs()->info('payments.currency_unverified', [
                    'transaction_id' => $transactionId,
                    'paid_currency' => $paidCurrency,
                ]);
            }

            // The entity may be a stale copy from the heap, so the claim is a conditional UPDATE: one callback flips is_paid 0 -> 1.
            $paidAt = new DateTimeImmutable();
            $claimed = $database->update(
                'payment_invoices',
                ['is_paid' => true, 'paid_at' => $paidAt, 'status' => InvoiceStates::PAID],
                [
                    'id' => $invoice->id,
                    'is_paid' => false,
                ],
            )->run();

            if ($claimed !== 1) {
                throw new InvoiceAlreadyPaidException('Invoice is already paid');
            }

            $gateway = PaymentGateway::findOne(['adapter' => $invoice->gateway]);

            // Use original currency amount for verification when currency conversion was applied
            $expectedAmount = $invoice->currency ? $invoice->originalAmount : $invoice->amount;
            $gatewayFee = PaymentMethods::invoiceFee($invoice, $gateway);

            $places = $invoiceCurrency !== null ? Money::places($invoiceCurrency) : Minor::PLACES;

            if (!$skipAmountVerification && GatewayRegistry::opensAmount($invoice->gateway)) {
                $amountsBefore = [$invoice->originalAmount, $invoice->amount];
                $this->takeOpenAmount($invoice, $this->amountVerifier->verifyOpen(
                    $verifyAmount,
                    $gatewayFee,
                    $gateway?->minimumAmount !== null
                        ? (float) $gateway->minimumAmount
                        : (float) ( $invoice->currency->minimum_value ?? 0 ),
                    (float) config('lk.max_single_amount', 1000000),
                    $transactionId,
                    $places,
                ));
            } elseif (!$skipAmountVerification) {
                $this->amountVerifier->verify($expectedAmount, $gatewayFee, $verifyAmount, $transactionId, $places);
            } elseif (GatewayRegistry::opensAmount($invoice->gateway)) {
                if ($manualAmount === null || trim($manualAmount) === '') {
                    throw new PaymentException(
                        'An open-amount invoice is credited by hand only with the amount received',
                    );
                }
                $amountsBefore = [$invoice->originalAmount, $invoice->amount];
                $this->takeOpenAmount($invoice, str_replace(',', '.', trim($manualAmount)));
            }

            $user = user()->get($invoice->user->id);

            if ($user === null) {
                throw new PaymentException('Payment user was not found');
            }

            $promo = $invoice->promoCode;
            $amount = $invoice->amount;
            $amountMinor = Minor::of($amount);

            $promoBonus = 0;
            $gatewayBonus = 0;

            if ($promo) {
                try {
                    $promoData = payments()
                        ->promo()
                        ->validate(
                            $promo->code,
                            $user->id,
                            $invoice->originalAmount,
                            true,
                            (string) $invoice->currency?->code,
                        );
                    // Percentage bonuses must be computed on the same base that is
                    // credited to the balance ($invoice->amount, site currency after
                    // conversion) — originalAmount is in the gateway currency.
                    $promoBonus = max(0, Minor::of($promoBonusCalculator($promoData, $amount)));
                } catch (PaymentPromoException $e) {
                    // The code became invalid between invoice creation and the
                    // webhook (expired, exhausted, already used). The customer has
                    // already paid — credit the base amount without the promo bonus
                    // instead of rolling back the whole payment.
                    $promo = null;
                    logs()->warning('payments.promo_revalidation_failed', [
                        'transaction_id' => $transactionId,
                        'reason' => $e->getMessage(),
                    ]);
                }
            }

            $chosen = $invoice->getAdditional()['method'] ?? null;
            // The window only offered the method; paying another way at the gateway must not earn its bonus.
            $bonusPercent =
                !$skipAmountVerification && is_string($chosen) && $chosen !== $paidVia
                    ? max(0.0, (float) ( $gateway->bonus ?? 0 ))
                    : PaymentMethods::invoiceBonus($invoice, $gateway);
            if ($bonusPercent > 0) {
                $gatewayBonus = Minor::percent($amountMinor, $bonusPercent);
            }

            $totalAmount = Minor::major($amountMinor + $promoBonus + $gatewayBonus);

            $additionalBefore = $invoice->getAdditional();
            $additional = $additionalBefore;
            unset($additional[self::GATEWAY_PAID]);
            if (!$skipAmountVerification && $verifyAmount !== null) {
                $additional[self::GATEWAY_PAID] = Minor::decimal(Minor::of($verifyAmount, $places), $places);
            }
            $invoice->setAdditional($additional);

            $statusBefore = $invoice->status;
            $invoice->isPaid = true;
            $invoice->paidAt = $paidAt;
            $invoice->status = InvoiceStates::PAID;
            $invoice->creditedAmount = $totalAmount;
            transaction($invoice)->run();

            if ($promo) {
                $usage = new PromoCodeUsage();
                $usage->promoCode = $promo;
                $usage->invoice = $invoice;
                $usage->user = $user;
                $usage->used_at = new DateTimeImmutable();
                transaction($usage)->run();
            }

            $meta = BalanceHistoryMeta::make()->invoiceId($invoice->id);
            if ($promo) {
                $meta->promoCodeId($promo->id);
            }
            if ($promoBonus > 0 || $gatewayBonus > 0) {
                $meta->set('promo_bonus', Minor::major($promoBonus))->set('gateway_bonus', Minor::major($gatewayBonus));
            }

            // Balance write within the same DB transaction: row lock + SQL write + ledger
            // row through the single core balance path.
            $balanceUser = $user;
            $balanceAfter = WalletLedger::apply(
                $balanceUser,
                $totalAmount,
                BalanceHistory::TYPE_TOPUP,
                'payment',
                $gateway ? $gateway->name : null,
                $meta,
            );

            $this->auditPaymentEvent('payment.invoice.paid', $invoice->transactionId, [
                'invoice_id' => $invoice->id,
                'user_id' => $balanceUser->id,
                'gateway' => $invoice->gateway,
                'amount' => $amount,
                'credited_amount' => $totalAmount,
                'verified_amount' => $verifyAmount,
                'balance_after' => $balanceAfter,
            ]);

            // Transactional outbox: the event row commits with the balance write, so credit and event cannot diverge.
            app(OutboxService::class)->append('payment.success', [
                'queue_job' => DispatchDomainEventJob::class,
                'data' => [
                    'event' => 'payment.success',
                    'invoice_id' => $invoice->id,
                    'user_id' => $balanceUser->id,
                    'amount' => $totalAmount,
                ],
            ]);

            $database->commit();

            // Dispatch only after a durable commit: listeners must never act on state that can still roll back.
            // A listener error stays local, so it cannot reach the outer catch and roll back a committed payment.
            try {
                $this->dispatcher->dispatch(new PaymentSuccessEvent($invoice, $user), PaymentSuccessEvent::NAME);
            } catch (Throwable $e) {
                logs()->error('PaymentSuccessEvent listener failed: ' . $e->getMessage());
            }

            // Notifications outside transaction
            if (function_exists('notify')) {
                try {
                    notify('core.balance_topup', $balanceUser, [
                        'amount' => number_format($totalAmount, 2),
                        'balance' => number_format($balanceUser->balance, 2),
                    ]);
                } catch (Throwable $e) {
                    logs()->error('Notification [core.balance_topup] failed: ' . $e->getMessage());
                }
            }

            // A charged-back user who paid the debt off buys again without an admin.
            ChargebackService::settleIfRepaid($balanceUser);
        } catch (PaymentException $e) {
            $this->undo($database, $invoice, $statusBefore, $amountsBefore, $additionalBefore);

            throw $e;
        } catch (Throwable $e) {
            $this->undo($database, $invoice, $statusBefore, $amountsBefore, $additionalBefore);

            // Our own failure, not a verdict on the payment: the caller may ask the
            // gateway to deliver the notification again.
            throw new RetryLater('Payment processing failed: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * The verified payment becomes the invoice: its base in the payer's currency and the
     * balance units it buys at the rate the invoice was opened with.
     *
     * @throws PaymentException more than an amount column holds
     */
    private function takeOpenAmount(PaymentInvoice $invoice, string $base): void
    {
        try {
            $originalMinor = Minor::of($base);
            $amountMinor = match (true) {
                $invoice->currency === null => $originalMinor,
                $invoice->exchangeRate !== null => Minor::convert($originalMinor, $invoice->exchangeRate),
                // No rate stored: the one the invoice's own two sums were made with.
                default => Minor::share(
                    Minor::of($invoice->amount),
                    $originalMinor,
                    Minor::of($invoice->originalAmount),
                ),
            };
        } catch (InvalidArgumentException) {
            throw new PaymentException('Payment amount exceeds maximum limit');
        }

        if ($amountMinor <= 0 || $amountMinor > InvoiceCreator::MAX_AMOUNT_MINOR) {
            throw new PaymentException('Payment amount is out of range for an invoice');
        }

        $invoice->originalAmount = Minor::major($originalMinor);
        $invoice->amount = Minor::major($amountMinor);
    }

    /**
     * Roll back and put the loaded entity back as it was. The rollback undoes the row,
     * not the entity: a retry in the same process would otherwise read it as already
     * paid and acknowledge an uncredited payment.
     *
     * @param ?string $statusBefore null until the entity was marked paid
     * @param ?array{0: float, 1: float} $amountsBefore set once an open amount replaced the invoice sums
     * @param ?array<string, mixed> $additionalBefore set once the confirmed amount was written
     */
    private function undo(
        DatabaseInterface $database,
        mixed $invoice,
        ?string $statusBefore,
        ?array $amountsBefore = null,
        ?array $additionalBefore = null,
    ): void {
        $database->rollback();

        if ($invoice instanceof PaymentInvoice && $additionalBefore !== null) {
            $invoice->setAdditional($additionalBefore);
        }

        if ($invoice instanceof PaymentInvoice && $amountsBefore !== null) {
            [$invoice->originalAmount, $invoice->amount] = $amountsBefore;
        }

        if ($invoice instanceof PaymentInvoice && $statusBefore !== null) {
            $invoice->isPaid = false;
            $invoice->paidAt = null;
            $invoice->status = $statusBefore;
            $invoice->creditedAmount = null;
        }
    }

    /**
     * @param array<string,mixed> $payload
     */
    private function auditPaymentEvent(string $action, ?string $transactionId, array $payload): void
    {
        /** @var AuditLogService $audit */
        $audit = app(AuditLogService::class);
        $audit->record($action, 'payment.invoice', $transactionId, $payload);
    }
}
