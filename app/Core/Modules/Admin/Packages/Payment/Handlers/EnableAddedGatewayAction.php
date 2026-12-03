<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Support\GatewayAddDraft;
use Flute\Admin\Packages\Payment\Support\PaymentAuditor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Modules\Payments\Services\CodeRedemption;

/** Wizard, step "Go live": switch the gateway this wizard saved on, then show the done screen. */
final class EnableAddedGatewayAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $gateway = GatewayAddDraft::gateway();
        if ($gateway === null) {
            return ActionResult::make()->location((string) url('/admin/payment/gateways/add?step=provider'));
        }

        app(AdminAuthorization::class)->authorizeRecord($gateway, 'payment-gateways.toggle', 'admin.payments');

        $refusal = $gateway->enabled ? null : app(CodeRedemption::class)->refusal($gateway);
        if ($refusal !== null) {
            return ActionResult::make()->toast($refusal, 'error');
        }

        if (!$gateway->enabled) {
            $gateway->enabled = true;
            $gateway->saveOrFail();
            cache()->delete('flute.payment_gateways');
            ( new PaymentAuditor() )->gatewayToggled($gateway);
        }

        return ActionResult::make()
            ->location((string) url('/admin/payment/gateways/add?step=done&id=' . $gateway->id))
            ->withDedicatedAudit();
    }
}
