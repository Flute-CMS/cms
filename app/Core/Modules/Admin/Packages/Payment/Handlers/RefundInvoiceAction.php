<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Pages\InvoiceViewPage;
use Flute\Admin\Packages\Payment\Support\ReversalPreview;
use Flute\Admin\Packages\Payment\Surfaces\InvoiceRefundSurface;
use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Enums\PaymentReversalType;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Gateway\OutcomeStatus;
use Flute\Core\Modules\Payments\Gateway\SiteRefund;
use Flute\Core\Modules\Payments\Reversals\PaymentReversal;
use Flute\Core\Modules\Payments\Services\Minor;
use Flute\Core\Modules\Payments\Services\RefundService;
use Flute\Core\Modules\Payments\Services\ReversalLedger;

/**
 * Admin refund of a paid invoice through the same core path as the gateway webhook (RefundService): proportional
 * debit, `refund` ledger row, audit, user notice. With "through the gateway" on (a driver implementing InitiatesRefunds)
 * the gateway returns the money first and its answer is applied; otherwise the refund is only recorded and the money
 * is returned in the PSP dashboard.
 */
final class RefundInvoiceAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $invoice = PaymentInvoice::findByPK((int) $ctx->input('id'));
        if (!$invoice instanceof PaymentInvoice) {
            return ActionResult::make()->toast(__('admin-payment.messages.invoice_not_found'), 'error');
        }

        if (!RefundService::permits($invoice)) {
            return ActionResult::make()->toast(__('def.action_forbidden'), 'error');
        }

        // The ledger counts in the currency's own minor unit: a finer amount is refused, not rounded away.
        $places = ReversalLedger::places($invoice->currency?->code);
        $amount = self::minor($ctx->input('amount'), $places);
        if ($amount === null || $amount <= 0) {
            return ActionResult::make()->validationErrors([
                'amount' => $amount === null
                    ? __('admin-payment.refunds.amount_decimals', [':places' => $places])
                    : __('admin-payment.refunds.amount_invalid'),
            ]);
        }

        $viaGateway =
            filter_var($ctx->input('via_gateway'), FILTER_VALIDATE_BOOLEAN)
            && app(SiteRefund::class)->supports($invoice);

        $nonce = preg_replace('/[^a-f0-9]/', '', (string) $ctx->input('nonce')) ?: bin2hex(random_bytes(8));

        if ($viaGateway) {
            return $this->throughGateway($invoice, $amount, $places, (string) $ctx->input('reason', ''), $nonce);
        }

        try {
            $applied = payments()
                ->processor()
                ->applyReversal(
                    new PaymentReversal(
                        PaymentReversalType::Refund,
                        (string) $invoice->transactionId,
                        'admin:' . $nonce,
                        $amount,
                        $invoice->currency?->code,
                        (string) $ctx->input('reason', ''),
                        places: $places,
                    ),
                    user()->getCurrentUser(),
                );
        } catch (PaymentException $e) {
            return ActionResult::make()->validationErrors(['amount' => $e->getMessage()]);
        }

        return self::done($applied ? 'done' : 'duplicate', $applied ? 'success' : 'info');
    }

    private function throughGateway(
        PaymentInvoice $invoice,
        int $amount,
        int $places,
        string $reason,
        string $nonce,
    ): ActionResult {
        // The gateway must not be asked for more than the ledger will take back.
        if ($amount > ReversalPreview::leftMinor($invoice)) {
            return ActionResult::make()->validationErrors(['amount' => __('admin-payment.refunds.amount_over')]);
        }

        try {
            $outcome = app(SiteRefund::class)->refund($invoice, Minor::decimal($amount, $places), $reason, $nonce);
        } catch (PaymentException $e) {
            // Translated by the driver, or core's «unavailable»: the gateway moved no money.
            return ActionResult::make()->validationErrors([
                'amount' => __('admin-payment.refunds.gateway_refused', [':reason' => $e->getMessage()]),
            ]);
        }

        ( new AdminAuditRecorder() )->record('admin.payment.refund_via_gateway', 'payment.invoice', $invoice->id, [
            'transaction_id' => $invoice->transactionId,
            'gateway' => $invoice->gateway,
            'amount' => Minor::decimal($amount, $places),
            'event_id' => $outcome->event?->eventId,
            'outcome' => $outcome->status->value,
            'reason' => $outcome->reason,
        ]);

        // The driver answered with something that is not a refund of this invoice: there is no event to replay.
        if ($outcome->reason === 'foreign_event') {
            return self::done('gateway_unrecorded', 'error');
        }

        return match ($outcome->status) {
            OutcomeStatus::Accepted => self::done('gateway_done', 'success'),
            OutcomeStatus::Duplicate => self::done('duplicate', 'info'),
            // The money left the gateway but our ledger did not follow: the journal row can be replayed.
            default => self::done('gateway_unapplied', 'error'),
        };
    }

    /** Minor units of what the form holds: 0 for anything that is not an amount, null when finer than `$places`. */
    private static function minor(mixed $input, int $places): ?int
    {
        $input = is_scalar($input) ? str_replace(',', '.', trim((string) $input)) : '';
        if (preg_match('/^\d{1,12}(?:\.(\d+))?$/', $input, $m) !== 1) {
            return 0;
        }

        return rtrim(substr($m[1] ?? '', $places), '0') === '' ? Minor::of($input, $places) : null;
    }

    private static function done(string $message, string $tone): ActionResult
    {
        return ActionResult::make()
            ->toast(__('admin-payment.refunds.' . $message), $tone)
            ->closeSurface(InvoiceRefundSurface::ID)
            ->reload(InvoiceViewPage::HEADER)
            ->reload(InvoiceViewPage::BODY)
            ->withDedicatedAudit();
    }
}
