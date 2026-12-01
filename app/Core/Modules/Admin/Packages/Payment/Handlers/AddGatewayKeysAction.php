<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Support\GatewayAddDraft;
use Flute\Admin\Packages\Payment\Support\GatewaySaver;
use Flute\Admin\Packages\Payment\Support\PaymentAuditor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

/**
 * Wizard step 'Keys': saves the gateway switched off, through GatewaySaver
 * (keys validated against the driver's rules and encrypted at rest); coming back updates it instead of creating a second.
 */
final class AddGatewayKeysAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $draft = GatewayAddDraft::get();
        $driver = (string) ( $draft['driver'] ?? '' );
        if ($driver === '' || !GatewayAddDraft::allowsDriver($driver)) {
            return ActionResult::make()->location((string) url('/admin/payment/gateways/add?step=provider'));
        }

        $data = ['currencies' => (array) ( $draft['currencies'] ?? [] )] + $ctx->all();
        unset($data['enabled']); // switched on only by the enable step
        $saver = new GatewaySaver();
        $gateway = GatewayAddDraft::gateway();

        if ($gateway !== null && $gateway->adapter === $driver) {
            $errors = $saver->save($gateway, $data);
            $action = 'admin.payment.gateway_updated';
        } else {
            [$gateway, $errors] = $saver->create(['adapter' => $driver, 'enabled' => false] + $data);
            $action = 'admin.payment.gateway_created';
        }

        if ($errors !== [] || $gateway === null) {
            return ActionResult::make()->validationErrors($errors);
        }

        ( new PaymentAuditor() )->gatewaySaved($gateway, $action);
        GatewayAddDraft::merge(['gateway' => $gateway->id]);

        return ActionResult::make()
            ->location((string) url('/admin/payment/gateways/add?step=test'))
            ->withDedicatedAudit();
    }
}
