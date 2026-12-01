<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Support;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Flute\Core\Modules\Payments\Services\ReversalLedger;

/**
 * Status of an invoice as admin screens show it: refund and dispute state wins over the plain paid flag.
 */
final class InvoiceStatus
{
    private const TONES = [
        'paid' => 'success',
        'dispute_won' => 'success',
        'unpaid' => 'warning',
        'review' => 'warning',
        'expired' => 'muted',
        'partially_refunded' => 'warning',
        'disputed' => 'warning',
    ];

    /**
     * Refund / dispute state per invoice, two queries for the whole list.
     *
     * @param list<PaymentInvoice> $invoices
     * @return array<int, string> invoice id => refunded|partially_refunded|disputed|charged_back|dispute_won
     */
    public static function reversals(array $invoices): array
    {
        if ($invoices === []) {
            return [];
        }

        $byId = [];
        foreach ($invoices as $invoice) {
            $byId[$invoice->id] = $invoice;
        }
        $in = new Parameter(array_keys($byId));
        $states = [];

        $sums = [];
        foreach (db()
            ->select('invoice_id', 'gateway_amount_places', new Fragment('SUM(gateway_amount_minor) AS refunded'))
            ->from('payment_reversals')
            ->where('invoice_id', 'IN', $in)
            ->where('type', 'refund')
            ->groupBy('invoice_id')
            ->groupBy('gateway_amount_places')
            ->fetchAll() as $r) {
            $sums[(int) $r['invoice_id']][] = $r;
        }
        foreach ($sums as $id => $rows) {
            $invoice = $byId[$id] ?? null;
            if ($invoice === null) {
                continue;
            }
            $refunded = ReversalLedger::folded($rows, ReversalLedger::places($invoice->currency?->code));
            $states[$id] = $refunded >= ReversalLedger::paidMinor($invoice) ? 'refunded' : 'partially_refunded';
        }

        $disputes = db()
            ->select('invoice_id', 'status')
            ->from('payment_chargebacks')
            ->where('invoice_id', 'IN', $in)
            ->fetchAll();
        foreach ($disputes as $d) {
            $states[(int) $d['invoice_id']] = match ((string) $d['status']) {
                'opened' => 'disputed',
                'won' => $states[(int) $d['invoice_id']] ?? 'dispute_won',
                default => 'charged_back',
            };
        }

        return $states;
    }

    /**
     * @param array<int, string> $reversals from reversals()
     */
    public static function of(PaymentInvoice $invoice, array $reversals): string
    {
        if (!$invoice->isPaid) {
            return match (true) {
                $invoice->status === InvoiceStates::FAILED => 'rejected',
                in_array($invoice->status, [InvoiceStates::REVIEW, InvoiceStates::DECIDING], true) => 'review',
                InvoiceStates::lapsed($invoice) => 'expired',
                default => 'unpaid',
            };
        }

        return $reversals[$invoice->id] ?? 'paid';
    }

    public static function tone(string $status): string
    {
        return self::TONES[$status] ?? 'danger';
    }

    public static function label(string $status): string
    {
        return __('admin-payment.status.' . $status);
    }
}
