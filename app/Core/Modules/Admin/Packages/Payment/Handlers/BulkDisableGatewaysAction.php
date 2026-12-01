<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Core\Database\Entities\PaymentGateway;

final class BulkDisableGatewaysAction extends AbstractBulkGatewayAction
{
    protected function ability(): string
    {
        return 'payment-gateways.toggle';
    }

    protected function apply(PaymentGateway $gateway): void
    {
        $gateway->enabled = false;
        $gateway->saveOrFail();
    }

    protected function message(): string
    {
        return 'admin-payment.messages.gateway_disabled';
    }

    protected function auditAction(): string
    {
        return 'admin.payment.gateway_disabled';
    }
}
