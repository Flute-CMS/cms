<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Surfaces\GatewayFormBuilder;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Modules\Payments\Services\CodeRedemption;
use RuntimeException;

final class BulkEnableGatewaysAction extends AbstractBulkGatewayAction
{
    protected function ability(): string
    {
        return 'payment-gateways.toggle';
    }

    protected function apply(PaymentGateway $gateway): void
    {
        // A code gateway with a fee or an unbound code currency stays off (skipped).
        $refusal = app(CodeRedemption::class)->refusal($gateway);
        if ($refusal !== null) {
            throw new RuntimeException($refusal);
        }

        if (GatewayFormBuilder::selectedCurrencyIds($gateway) === []) {
            throw new RuntimeException(__('admin-payment.errors.currency_required'));
        }

        $gateway->enabled = true;
        $gateway->saveOrFail();
    }

    protected function message(): string
    {
        return 'admin-payment.messages.gateway_enabled';
    }

    protected function auditAction(): string
    {
        return 'admin.payment.gateway_enabled';
    }
}
