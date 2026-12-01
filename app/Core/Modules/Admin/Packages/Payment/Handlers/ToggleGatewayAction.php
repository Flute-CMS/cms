<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Support\PaymentAuditor;
use Flute\Admin\Packages\Payment\Surfaces\GatewayFormBuilder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Modules\Payments\Services\CodeRedemption;

/**
 * Toggle a gateway's enabled flag, busting the gateways cache and reloading the table fragment.
 * Per-record authorization runs upstream in the descriptor's authorizeRecord guard.
 */
final class ToggleGatewayAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $gateway = $id > 0 ? PaymentGateway::findByPK($id) : null;

        if ($gateway === null) {
            return ActionResult::make()->toast(__('admin-payment.messages.gateway_not_found'), 'error');
        }

        $refusal = $gateway->enabled ? null : app(CodeRedemption::class)->refusal($gateway);
        if ($refusal !== null) {
            return ActionResult::make()->toast($refusal, 'error');
        }

        if (!$gateway->enabled && GatewayFormBuilder::selectedCurrencyIds($gateway) === []) {
            return ActionResult::make()->toast(__('admin-payment.errors.currency_required'), 'error');
        }

        $gateway->enabled = !$gateway->enabled;
        $gateway->saveOrFail();
        cache()->delete('flute.payment_gateways');

        ( new PaymentAuditor() )->gatewayToggled($gateway);

        return ActionResult::make()
            ->toast(
                $gateway->enabled
                    ? __('admin-payment.messages.gateway_enabled')
                    : __('admin-payment.messages.gateway_disabled'),
                'success',
            )
            ->reload('gateways-table')
            ->withDedicatedAudit();
    }
}
