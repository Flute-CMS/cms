<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Pages\InvoiceViewPage;
use Flute\Admin\Packages\Payment\Surfaces\InvoiceChargebackSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;

/**
 * Records a chargeback on a paid invoice through the same core hook the gateway drivers call, so debit, ledger and audit match.
 */
final class MarkInvoiceChargebackAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $invoice = PaymentInvoice::findByPK((int) $ctx->input('id'));

        if (!$invoice instanceof PaymentInvoice) {
            return ActionResult::make()->toast(__('admin-payment.messages.invoice_not_found'), 'error');
        }

        // Debits the payer and may block their purchases: never on oneself, boss-only on bosses.
        if (!user()->canAdjustBalanceOf($invoice->user)) {
            return ActionResult::make()->toast(__('def.action_forbidden'), 'error');
        }

        try {
            $chargeback = payments()
                ->processor()
                ->markChargeback(
                    (string) $invoice->transactionId,
                    trim((string) $ctx->input('reason', '')) ?: __('admin-payment.chargebacks.manual_reason'),
                    user()->getCurrentUser(),
                );
        } catch (PaymentException $e) {
            return ActionResult::make()->validationErrors(['_form' => __('admin-payment.chargebacks.failed', [
                '%message%' => $e->getMessage(),
            ])]);
        }

        return ActionResult::make()
            ->toast(
                __(
                    $chargeback->resolvedAt === null
                        ? 'admin-payment.chargebacks.marked'
                        : 'admin-payment.chargebacks.marked_no_debt',
                ),
                'success',
            )
            ->closeSurface(InvoiceChargebackSurface::ID)
            ->reload(InvoiceViewPage::HEADER)
            ->reload(InvoiceViewPage::BODY)
            ->withDedicatedAudit();
    }
}
