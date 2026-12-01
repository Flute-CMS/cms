<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Support\GatewaySaver;
use Flute\Admin\Packages\Payment\Support\PaymentAuditor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PaymentGateway;

/**
 * Update an existing gateway's common fields and driver settings; saves through GatewaySaver, errors stream inline.
 * Per-record authorization runs upstream in authorizeRecord; the trusted id is re-resolved here.
 */
final class UpdateGatewayAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $gateway = $id > 0 ? PaymentGateway::findByPK($id) : null;

        if ($gateway === null) {
            return ActionResult::make()->toast(__('admin-payment.messages.gateway_not_found'), 'error');
        }

        $errors = ( new GatewaySaver() )->save($gateway, $ctx->all());

        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        ( new PaymentAuditor() )->gatewaySaved($gateway, 'admin.payment.gateway_updated');

        return ActionResult::make()
            ->toast(__('admin-payment.messages.gateway_updated'), 'success')
            ->withDedicatedAudit();
    }
}
