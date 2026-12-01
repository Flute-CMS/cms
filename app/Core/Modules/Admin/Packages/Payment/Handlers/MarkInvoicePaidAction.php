<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Pages\InvoiceViewPage;
use Flute\Admin\Packages\Payment\Support\PaymentAuditor;
use Flute\Admin\Packages\Payment\Surfaces\InvoiceMarkPaidSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Throwable;

/**
 * Mark a single invoice as paid through the payment processor, the only path that writes balance, ledger and audit.
 * Per-record authorization runs upstream; an invoice with no transaction id is not creditable and reports an error.
 */
final class MarkInvoicePaidAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $invoice = $id > 0 ? PaymentInvoice::findByPK($id) : null;

        if ($invoice === null) {
            return ActionResult::make()->toast(__('admin-payment.messages.invoice_not_found'), 'error');
        }

        if ($invoice->isPaid) {
            return ActionResult::make()->toast(__('admin-payment.messages.invoice_marked_paid'), 'info');
        }

        // A manual credit is a balance top-up: same rule as the profile balance
        // edit (never self, boss-only on bosses, priority-bounded).
        if (!user()->canAdjustBalanceOf($invoice->user)) {
            return ActionResult::make()->toast(__('def.action_forbidden'), 'error');
        }

        // The invoice of a gateway that learns the sum after the payment holds only the payer's hint.
        $open = GatewayRegistry::opensAmount($invoice->gateway);
        $amount = $open ? trim((string) $ctx->input('amount', '')) : null;
        if ($open && !is_numeric(str_replace(',', '.', (string) $amount))) {
            return ActionResult::make()->validationErrors(['amount' => __('admin-payment.open_amount.required')]);
        }

        try {
            payments()->processor()->setInvoiceAsPaidManually((string) $invoice->transactionId, $amount);
        } catch (PaymentException $e) {
            return ActionResult::make()->toast(__('admin-payment.messages.save_error', [
                'message' => $e->getMessage(),
            ]), 'error');
        } catch (Throwable $e) {
            // A database or driver error stays in the log, not in the toast.
            logs()->error($e);

            return ActionResult::make()->toast(__('admin-payment.messages.save_error', [
                'message' => __('def.unknown_error'),
            ]), 'error');
        }

        ( new PaymentAuditor() )->invoiceMarkedPaid($invoice);

        $result = ActionResult::make()->toast(__('admin-payment.messages.invoice_marked_paid'), 'success');
        if ($open) {
            $result = $result
                ->closeSurface(InvoiceMarkPaidSurface::ID)
                ->reload(InvoiceViewPage::HEADER)
                ->reload(InvoiceViewPage::BODY);
        }

        return $result->reload('invoices-table')->withDedicatedAudit();
    }
}
