<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Listeners;

use Flute\Admin\Packages\Search\Events\AdminSearchEvent;
use Flute\Admin\Packages\Search\Services\AdminSearchResult;
use Flute\Core\Database\Entities\PaymentInvoice;

/**
 * Invoices in ⌘K: "1042" / "#1042" is the invoice number, anything longer
 * matches the gateway transaction id.
 */
class InvoiceSearchListener
{
    public static function handle(AdminSearchEvent $event): void
    {
        $term = ltrim(trim($event->getValue()), '#');

        if (!$event->wants('invoices') || $term === '' || !user()->can('admin.payments')) {
            return;
        }

        $byId = ctype_digit($term);
        if (!$byId && mb_strlen($term, 'UTF-8') < 4) {
            return;
        }

        $query = PaymentInvoice::query()->load('currency');
        $byId
            ? $query->where('id', (int) $term)
            : $query->where('transactionId', 'LIKE', '%' . addcslashes($term, '%_\\') . '%');

        /** @var list<PaymentInvoice> $invoices */
        $invoices = $query->limit(5)->fetchAll();

        foreach ($invoices as $invoice) {
            $amount = $invoice->currency
                ? number_format($invoice->originalAmount, 2, '.', ' ') . ' ' . $invoice->currency->code
                : number_format($invoice->amount, 2, '.', ' ') . ' ' . (string) config('lk.currency_view', '');

            $event->add(
                (new AdminSearchResult(
                    __('search.invoice_title', ['id' => $invoice->id]),
                    (string) url('/admin/payment/invoices/' . $invoice->id),
                    'sl.linear.bill',
                    __('search.category_invoices'),
                    $byId ? 92 : 70,
                ))
                    ->setGroup('invoices')
                    ->setSubtitle(
                        ( $invoice->isPaid ? __('search.meta.paid') : __('search.meta.unpaid') )
                            . ' · '
                            . $invoice->gateway
                            . ' · '
                            . $invoice->createdAt->format('d.m.Y'),
                    )
                    ->setHint(trim($amount)),
            );
        }
    }
}
