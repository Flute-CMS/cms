<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Support\PaymentAuditor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Services\PaymentsCleaner;

final class DeleteInvoiceAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $invoice = $id > 0 ? PaymentInvoice::findByPK($id) : null;

        if ($invoice === null) {
            return ActionResult::make()->toast(__('admin-payment.messages.invoice_not_found'), 'error');
        }

        // Refunds and chargebacks are counted against a paid invoice's credit record.
        if (!PaymentsCleaner::deleteUnpaid($invoice)) {
            return ActionResult::make()->toast(__('admin-payment.events.reasons.already_paid'), 'error');
        }

        ( new PaymentAuditor() )->invoiceDeleted($invoice);

        return ActionResult::make()
            ->toast(__('admin-payment.messages.invoice_deleted'), 'success')
            ->reload('invoices-table')
            ->withDedicatedAudit();
    }
}
