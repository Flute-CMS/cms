<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Support\PaymentAuditor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PaymentGateway;

/**
 * Delete a single gateway, busting caches and reloading the gateways table fragment.
 * Per-record authorization (IDOR gate) runs upstream in the descriptor's authorizeRecord guard.
 */
final class DeleteGatewayAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $gateway = $id > 0 ? PaymentGateway::findByPK($id) : null;

        if ($gateway === null) {
            return ActionResult::make()->toast(__('admin-payment.messages.gateway_not_found'), 'error');
        }

        ( new PaymentAuditor() )->gatewayDeleted($gateway);

        $gateway->delete();
        cache()->delete('flute.payment_gateways');
        cache()->delete('flute.currencies');

        return ActionResult::make()
            ->toast(__('admin-payment.messages.gateway_deleted'), 'success')
            ->reload('gateways-table')
            ->withDedicatedAudit();
    }
}
