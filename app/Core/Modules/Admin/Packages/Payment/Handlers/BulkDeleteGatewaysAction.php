<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Core\Database\Entities\PaymentGateway;

final class BulkDeleteGatewaysAction extends AbstractBulkGatewayAction
{
    protected function ability(): string
    {
        return 'payment-gateways.delete';
    }

    protected function apply(PaymentGateway $gateway): void
    {
        $gateway->delete();
    }

    protected function message(): string
    {
        return 'admin-payment.messages.gateway_deleted';
    }

    protected function auditAction(): string
    {
        return 'admin.payment.gateway_deleted';
    }

    protected function auditBeforeApply(): bool
    {
        return true;
    }
}
