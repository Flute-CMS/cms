<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Services;

use Cycle\Database\Injection\Fragment;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\PaymentReversalRecord;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Gateway\GatewayCheckout;
use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Core\Modules\Payments\Gateway\PaymentMethods;
use Flute\Core\Modules\Payments\Processors\GatewayPaymentDataBuilder;
use Flute\Core\Modules\Payments\Processors\PaymentCreditor;
use Flute\Core\Queue\Jobs\DispatchDomainEventJob;
use Flute\Core\Queue\OutboxService;
use InvalidArgumentException;
use Symfony\Contracts\EventDispatcher\Event;
use Throwable;

/**
 * Shared bookkeeping for refunds and disputes. Every method runs in the caller's transaction, after {@see lockPaidInvoice()}.
 */
final class ReversalLedger
{
    /**
     * Lock the invoice row and check it can be reversed.
     *
     * @throws PaymentException unknown invoice, not paid, or reported by another gateway
     *
     * @return array{id: int, user_id: int, amount: string, credited: ?string, paid_minor: int, currency: ?string, gateway: string}
     */
    public static function lockPaidInvoice(string $transactionId, ?string $expectedGateway = null): array
    {
        $row = db()
            ->select(
                'id',
                'user_id',
                'is_paid',
                'amount',
                'original_amount',
                'credited_amount',
                'currency_id',
                'gateway',
                'additional',
            )
            ->from('payment_invoices')
            ->where('transaction_id', trim($transactionId))
            ->forUpdate()
            ->run()
            ->fetch();

        if (!is_array($row)) {
            throw new PaymentException("Invoice wasn't found");
        }
        if (!(bool) $row['is_paid']) {
            throw new PaymentException('Invoice is not paid');
        }
        if ($expectedGateway !== null && (string) $row['gateway'] !== $expectedGateway) {
            throw new PaymentException('Invoice belongs to another gateway');
        }

        $currency = null;
        if ($row['currency_id'] !== null) {
            $code = db()
                ->select('code')
                ->from('currencies')
                ->where('id', (int) $row['currency_id'])
                ->run()
                ->fetchColumn();
            $currency = is_string($code) && $code !== '' ? strtoupper($code) : null;
        }

        $amount = (string) $row['amount'];
        $additional = json_decode((string) ( $row['additional'] ?? '' ), true);

        return [
            'id' => (int) $row['id'],
            'user_id' => (int) $row['user_id'],
            'amount' => $amount,
            'credited' => $row['credited_amount'] !== null ? (string) $row['credited_amount'] : null,
            'paid_minor' => self::paidLedger(
                is_array($additional) ? $additional : [],
                $currency !== null ? (string) $row['original_amount'] : $amount,
                $currency,
                (string) $row['gateway'],
            ),
            'currency' => $currency,
            'gateway' => (string) $row['gateway'],
        ];
    }

    /** What the payer paid, fee included, in the invoice currency's minor units ({@see places()}). */
    public static function paidMinor(PaymentInvoice $invoice): int
    {
        return self::paidLedger(
            $invoice->getAdditional(),
            (string) ( $invoice->currency !== null ? $invoice->originalAmount : $invoice->amount ),
            $invoice->currency?->code,
            $invoice->gateway,
        );
    }

    /** @param array<array-key, mixed> $additional */
    private static function paidLedger(array $additional, string $base, ?string $currency, string $adapter): int
    {
        return self::isIso($currency)
            ? self::paid($additional, $base, $currency, $adapter)->minor
            : GatewayPaymentDataBuilder::withFee($base, self::fee($additional, $adapter));
    }

    /**
     * Decimals of the refund ledger for an invoice currency: the currency's own (0 for JPY, 3 for KWD); a code saved
     * before currencies were checked (`COINS`) is no ISO currency and keeps two.
     */
    public static function places(?string $currency): int
    {
        return self::isIso($currency) ? Money::places(self::code($currency)) : Minor::PLACES;
    }

    /** Between ledger scales; a finer amount going to a coarser scale is rounded up, never down. */
    public static function rescale(int $minor, int $from, int $to): int
    {
        if ($to >= $from) {
            return $minor * ( 10 ** ( $to - $from ) );
        }

        $step = 10 ** ( $from - $to );

        return intdiv($minor, $step) + ( ( $minor % $step ) > 0 ? 1 : 0 );
    }

    /** A refund row's amount for people: rows written before the scale was kept are ×100. */
    public static function shown(int $minor, ?int $places): string
    {
        $places ??= Minor::PLACES;

        return number_format($minor / ( 10 ** $places ), $places, '.', ' ');
    }

    private static function code(?string $currency): string
    {
        return strtoupper(trim((string) ( $currency ?? GatewayCheckout::FALLBACK_CURRENCY )));
    }

    private static function isIso(?string $currency): bool
    {
        return preg_match('/^[A-Z]{3}$/', self::code($currency)) === 1;
    }

    /** What the gateway took for a paid invoice, in its own currency: what a refund through it may give back. */
    public static function paidMoney(PaymentInvoice $invoice): Money
    {
        return self::paid(
            $invoice->getAdditional(),
            (string) ( $invoice->currency !== null ? $invoice->originalAmount : $invoice->amount ),
            $invoice->currency?->code,
            $invoice->gateway,
        );
    }

    /**
     * The amount the gateway confirmed at the credit; an invoice credited without one (by hand, or before it was
     * kept) falls back to base plus the invoice's fee, rounded in the currency's own minor unit as at checkout.
     *
     * @param array<array-key, mixed> $additional
     */
    private static function paid(array $additional, string $base, ?string $currency, string $adapter): Money
    {
        $currency = strtoupper(trim((string) ( $currency ?? GatewayCheckout::FALLBACK_CURRENCY )));
        $confirmed = $additional[PaymentCreditor::GATEWAY_PAID] ?? null;
        if (is_string($confirmed)) {
            try {
                return Money::ofMajor($confirmed, $currency);
            } catch (InvalidArgumentException $e) {
                logs()->warning('payments.gateway_paid_unreadable', [
                    'value' => $confirmed,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return Money::ofMinor(
            GatewayPaymentDataBuilder::withFee($base, self::fee($additional, $adapter), Money::places($currency)),
            $currency,
        );
    }

    /** @param array<array-key, mixed> $additional */
    private static function fee(array $additional, string $adapter): float
    {
        $gateway = is_numeric($additional['fee'] ?? null) ? null : PaymentGateway::findOne(['adapter' => $adapter]);

        return PaymentMethods::storedRate($additional, $gateway, 'fee');
    }

    public static function isDuplicate(int $invoiceId, string $eventId): bool
    {
        return (
            db()
                ->select()
                ->from('payment_reversals')
                ->where('invoice_id', $invoiceId)
                ->where('event_id', $eventId)
                ->count() > 0
        );
    }

    /** Refunded so far, in minor units with `$places` decimals ({@see places()} of the invoice currency). */
    public static function refundedMinor(int $invoiceId, int $places): int
    {
        $rows = db()
            ->select('gateway_amount_places', new Fragment('SUM(gateway_amount_minor) AS refunded'))
            ->from('payment_reversals')
            ->where('invoice_id', $invoiceId)
            ->where('type', 'refund')
            ->groupBy('gateway_amount_places')
            ->fetchAll();

        return self::folded($rows, $places);
    }

    /**
     * Sums per scale (`gateway_amount_places`, `refunded`) brought to one: null is the ×100 of rows written before the
     * scale was kept.
     *
     * @param iterable<array<string, mixed>> $sums
     */
    public static function folded(iterable $sums, int $places): int
    {
        $total = 0;
        foreach ($sums as $sum) {
            $from = $sum['gateway_amount_places'] ?? null;
            $total += self::rescale((int) $sum['refunded'], $from === null ? Minor::PLACES : (int) $from, $places);
        }

        return $total;
    }

    /** What is still on the balance from this invoice: credited amount minus reversals so far (>= 0). */
    public static function remainingCredit(array $invoice): float
    {
        return Minor::major(self::remainingMinor($invoice));
    }

    public static function remainingMinor(array $invoice): int
    {
        $delta = db()->select()->from('payment_reversals')->where('invoice_id', $invoice['id'])->sum('balance_delta');

        return max(0, self::creditedMinor($invoice) + Minor::of((string) ( $delta ?? '0' )));
    }

    /** What the invoice put on the balance, bonuses included. */
    public static function creditedAmount(array $invoice): float
    {
        return Minor::major(self::creditedMinor($invoice));
    }

    /**
     * {@see creditedAmount()} in minor units: the amount stored when the invoice was
     * paid. An invoice paid before that column existed is found by its topup ledger
     * row, and failing that counts as its own amount.
     */
    public static function creditedMinor(array $invoice): int
    {
        if (( $invoice['credited'] ?? null ) !== null) {
            return Minor::of($invoice['credited']);
        }

        $rows = db()
            ->select('amount', 'additional')
            ->from('balance_histories')
            ->where('user_id', $invoice['user_id'])
            ->where('type', BalanceHistory::TYPE_TOPUP)
            ->where('source', 'payment')
            ->orderBy('id', 'DESC')
            ->limit(500)
            ->run()
            ->fetchAll();

        foreach ($rows as $row) {
            $meta = json_decode((string) ( $row['additional'] ?? '' ), true);
            if (is_array($meta) && (int) ( $meta['invoice_id'] ?? 0 ) === $invoice['id']) {
                return Minor::of((string) $row['amount']);
            }
        }

        return Minor::of($invoice['amount']);
    }

    public static function record(
        array $invoice,
        string $type,
        string $eventId,
        float $balanceDelta,
        ?int $gatewayAmountMinor,
        string $reason,
        ?User $actor,
        int $places = Minor::PLACES,
    ): PaymentReversalRecord {
        $record = new PaymentReversalRecord();
        $record->invoice = PaymentInvoice::findByPK($invoice['id']);
        $record->type = $type;
        $record->eventId = $eventId;
        $record->balanceDelta = Minor::major(Minor::of($balanceDelta));
        $record->gatewayAmountMinor = $gatewayAmountMinor;
        $record->gatewayAmountPlaces = $gatewayAmountMinor !== null ? $places : null;
        $record->reason = mb_substr($reason, 0, 255);
        $record->actor = $actor;
        $record->saveOrFail();

        return $record;
    }

    /**
     * Enroll the domain event in the caller's transaction: the relay delivers it even
     * when the process dies between the commit and {@see announce()}.
     *
     * @param array<string, mixed> $data what the event carries besides its ids
     */
    public static function enroll(string $event, PaymentReversalRecord $record, User $user, array $data = []): void
    {
        app(OutboxService::class)->append($event, [
            'queue_job' => DispatchDomainEventJob::class,
            'data' =>
                [
                    'event' => $event,
                    'invoice_id' => $record->invoice->id,
                    'user_id' => $user->id,
                    'reversal_id' => $record->id,
                ] + $data,
        ]);
    }

    /** Call after the commit only: a failing listener must not undo committed money. */
    public static function announce(Event $event, string $name): void
    {
        try {
            events()->dispatch($event, $name);
        } catch (Throwable $e) {
            logs()->error('Listener of [' . $name . '] failed: ' . $e->getMessage());
        }
    }

    /** Refund state for display: null, 'partially_refunded' or 'refunded'. */
    public static function refundStatus(int $invoiceId, int $paidMinor, int $places): ?string
    {
        $refunded = self::refundedMinor($invoiceId, $places);

        return match (true) {
            $refunded <= 0 => null,
            $refunded >= $paidMinor => 'refunded',
            default => 'partially_refunded',
        };
    }
}
