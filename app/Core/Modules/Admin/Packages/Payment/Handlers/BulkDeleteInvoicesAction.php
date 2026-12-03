<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Support\BulkOutcome;
use Flute\Admin\Packages\Payment\Support\PaymentAuditor;
use Flute\Admin\Support\SelectedIdNormalizer;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Services\PaymentsCleaner;
use Throwable;

/**
 * Bulk-delete the selected unpaid invoices; a paid, forbidden or failing row never aborts the batch.
 */
final class BulkDeleteInvoicesAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $ids = SelectedIdNormalizer::normalize($ctx->input('selected'));
        if ($ids === []) {
            return ActionResult::make()->toast(__('admin-payment.messages.nothing_selected'), 'info');
        }

        $auth = app(AdminAuthorization::class);
        $auditor = new PaymentAuditor();
        $done = 0;

        foreach ($ids as $id) {
            $invoice = PaymentInvoice::findByPK($id);
            if ($invoice === null || $invoice->isPaid) {
                continue;
            }

            try {
                $auth->authorizeRecord($invoice, 'payment-invoices.delete', 'admin.payments');
            } catch (Throwable) {
                continue;
            }

            try {
                if (PaymentsCleaner::deleteUnpaid($invoice)) {
                    $auditor->invoiceDeleted($invoice);
                    $done++;
                }
            } catch (Throwable $e) {
                logs()->warning($e);
            }
        }

        return BulkOutcome::toast(
            ActionResult::make(),
            __('admin-payment.messages.invoice_deleted'),
            $done,
            count($ids) - $done,
        )
            ->reload('invoices-table')
            ->withDedicatedAudit();
    }
}
