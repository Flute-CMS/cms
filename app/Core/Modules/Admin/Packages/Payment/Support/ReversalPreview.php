<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Support;

use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Services\Minor;
use Flute\Core\Modules\Payments\Services\ReversalLedger;

/**
 * Before → after strip of the refund and chargeback modals, using the ReversalLedger numbers the services use.
 * Read-only, no lock: the service recomputes under the invoice lock on submit.
 */
final class ReversalPreview
{
    /** Still refundable, invoice currency minor units ({@see ReversalLedger::places()}). */
    public static function leftMinor(PaymentInvoice $invoice): int
    {
        return max(
            0,
            ReversalLedger::paidMinor($invoice)
            - ReversalLedger::refundedMinor($invoice->id, ReversalLedger::places($invoice->currency?->code)),
        );
    }

    public static function refund(PaymentInvoice $invoice): Component
    {
        $row = self::row($invoice);
        $remaining = ReversalLedger::remainingCredit($row);
        $before = $invoice->user->balance;

        // Default amount = everything left, which takes exactly the remaining credit.
        return self::strip($invoice, $before, self::minus($before, $remaining), false, [
            'before' => $before,
            'remaining' => $remaining,
            'credited' => ReversalLedger::creditedAmount($row),
            'paid' => max(1, ReversalLedger::paidMinor($invoice)),
            'left' => self::leftMinor($invoice),
            'places' => ReversalLedger::places($invoice->currency?->code),
        ]);
    }

    public static function chargeback(PaymentInvoice $invoice): Component
    {
        $before = $invoice->user->balance;
        $after = self::minus($before, ReversalLedger::remainingCredit(self::row($invoice)));

        return self::strip($invoice, $before, $after, $after < 0, []);
    }

    /** @param array<string, scalar> $calc */
    private static function strip(
        PaymentInvoice $invoice,
        float $before,
        float $after,
        bool $blocks,
        array $calc,
    ): Component {
        return Component::make('raw', 'invoice-reversal-preview')->props([
            'html' => (string) view('admin-payment::reversal-preview', [
                'name' => $invoice->user->name,
                'before' => $before,
                'after' => $after,
                'unit' => (string) config('lk.currency_view', ''),
                'calc' => $calc,
                'blocks' => $blocks,
            ])->toHtml(),
        ]);
    }

    private static function minus(float $balance, float $amount): float
    {
        return Minor::major(Minor::of($balance) - Minor::of($amount));
    }

    /** @return array{id: int, user_id: int, amount: float, credited: ?float} */
    private static function row(PaymentInvoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'user_id' => $invoice->user->id,
            'amount' => $invoice->amount,
            'credited' => $invoice->creditedAmount,
        ];
    }
}
