<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Support\BulkOutcome;
use Flute\Admin\Packages\Payment\Support\PaymentAuditor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\PaymentInvoice;
use Throwable;

/**
 * Bulk-mark the selected invoices as paid, each id authorized per record and credited through the payment processor.
 * Already-paid invoices and ones without a transaction id are skipped; one failing row never aborts the batch.
 */
final class BulkMarkInvoicesPaidAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $ids = $ctx->input('selected', []);
        if (!is_array($ids) || $ids === []) {
            return ActionResult::make()->toast(__('admin-payment.messages.nothing_selected'), 'info');
        }

        $auth = app(AdminAuthorization::class);
        $auditor = new PaymentAuditor();
        $done = 0;

        foreach ($ids as $raw) {
            $id = (int) $raw;
            if ($id <= 0) {
                continue;
            }

            $invoice = PaymentInvoice::findByPK($id);
            if ($invoice === null || $invoice->isPaid) {
                continue;
            }

            try {
                $auth->authorizeRecord($invoice, 'payment-invoices.markPaid', 'admin.payments');
            } catch (Throwable) {
                continue;
            }

            if (!user()->canAdjustBalanceOf($invoice->user)) {
                continue;
            }

            try {
                payments()->processor()->setInvoiceAsPaidManually((string) $invoice->transactionId);
                $auditor->invoiceMarkedPaid($invoice);
                $done++;
            } catch (Throwable $e) {
                logs()->warning($e);
            }
        }

        return BulkOutcome::toast(
            ActionResult::make(),
            __('admin-payment.messages.invoice_marked_paid'),
            $done,
            count($ids) - $done,
        )
            ->reload('invoices-table')
            ->withDedicatedAudit();
    }
}
