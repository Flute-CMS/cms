<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Support;

use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\PaymentInvoice;

final class PaymentAuditor
{
    public function invoiceMarkedPaid(PaymentInvoice $invoice): void
    {
        ( new AdminAuditRecorder() )->record('admin.payment.invoice_marked_paid', 'payment.invoice', $invoice->id, [
            'transaction_id' => $invoice->transactionId,
            'amount' => $invoice->amount ?? null,
            'user_id' => $invoice->user->id ?? null,
        ]);
    }

    public function invoiceDeleted(PaymentInvoice $invoice): void
    {
        ( new AdminAuditRecorder() )->record('admin.payment.invoice_deleted', 'payment.invoice', $invoice->id, [
            'transaction_id' => $invoice->transactionId,
            'amount' => $invoice->amount ?? null,
            'was_paid' => $invoice->isPaid,
        ]);
    }

    /**
     * Accepts any invoice-shaped object and reads properties defensively:
     * audit is strictly additive and must never fail the purchase itself
     * (PurchaseAction's catch(Throwable) would turn it into a user-facing error).
     */
    public function purchaseInitiated(
        object $invoice,
        string $gateway,
        string $currency,
        bool $promoApplied = false,
    ): void {
        $id = $invoice->id ?? null;

        if (!is_int($id)) {
            // Fail-soft, but a lost invoice id must stay detectable in logs.
            logs()->warning('audit: payment.purchase_initiated recorded without invoice id');
        }

        ( new AdminAuditRecorder() )->record(
            'payment.purchase_initiated',
            'payment.invoice',
            is_int($id) ? $id : null,
            [
                'transaction_id' => $invoice->transactionId ?? null,
                'amount' => $invoice->amount ?? null,
                'gateway' => $gateway,
                'currency' => $currency,
                'promo_applied' => $promoApplied,
                'user_id' => $invoice->user->id ?? null,
            ],
        );
    }

    public function gatewaySaved(PaymentGateway $gateway, string $action): void
    {
        $this->gatewayEvent($gateway, $action);
    }

    public function gatewayToggled(PaymentGateway $gateway): void
    {
        $this->gatewayEvent($gateway, 'admin.payment.gateway_toggled', [
            'enabled' => $gateway->enabled,
        ]);
    }

    public function gatewayDeleted(PaymentGateway $gateway): void
    {
        $this->gatewayEvent($gateway, 'admin.payment.gateway_deleted');
    }

    public function promoSaved(\Flute\Core\Database\Entities\PromoCode $promo, string $action): void
    {
        ( new AdminAuditRecorder() )->record($action, 'payment.promo', $promo->id, [
            'code' => $promo->code,
            'type' => $promo->type,
            'value' => $promo->value,
        ]);
    }

    public function promoDeleted(\Flute\Core\Database\Entities\PromoCode $promo): void
    {
        ( new AdminAuditRecorder() )->record('admin.payment.promo_deleted', 'payment.promo', $promo->id, [
            'code' => $promo->code,
        ]);
    }

    /**
     * @param array<string,mixed> $extra
     */
    public function gatewayEvent(PaymentGateway $gateway, string $action, array $extra = []): void
    {
        ( new AdminAuditRecorder() )->record($action, 'payment.gateway', $gateway->id, [
            'name' => $gateway->name,
            'adapter' => $gateway->adapter ?? null,
            'enabled' => $gateway->enabled ?? null,
        ] + $extra);
    }
}
