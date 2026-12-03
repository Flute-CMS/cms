<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Support\DriverFields;
use Flute\Admin\Packages\Payment\Support\GatewayProbe;
use Flute\Admin\Packages\Payment\Support\PaymentAuditor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PaymentGateway;

/**
 * "Check settings" on the gateway page: asks the gateway whether it accepts the
 * SAVED keys ({@see \Flute\Core\Modules\Payments\Contracts\ChecksCredentials}).
 * Writes its own audit row: the generic one would snapshot the posted keys.
 */
final class CheckGatewayAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $gateway = PaymentGateway::findByPK((int) $ctx->input('id'));
        if (!$gateway instanceof PaymentGateway) {
            return self::answer(__('admin-payment.messages.gateway_not_found'), 'error');
        }

        if (DriverFields::validate(DriverFields::rules($gateway->adapter), $gateway->getSettings()) !== []) {
            return self::answer(__('admin-payment.check.incomplete'), 'error');
        }

        $check = ( new GatewayProbe() )->credentials($gateway);
        $status = (string) ( $check['status'] ?? 'unsupported' );

        ( new PaymentAuditor() )->gatewayEvent($gateway, 'admin.payment.gateway_checked', ['outcome' => $status]);

        return match ($status) {
            'ok' => self::answer(__('admin-payment.check.accepted'), 'success'),
            'fail' => self::answer(__('admin-payment.check.refused', [
                ':reason' => (string) ( $check['detail'] ?? '' ),
            ]), 'error'),
            'warn' => self::answer(__('admin-payment.check.unreachable'), 'warning'),
            'skip' => self::answer(__('admin-payment.check.too_many'), 'error'),
            default => self::answer(__('admin-payment.check.unsupported'), 'info'),
        };
    }

    private static function answer(string $message, string $tone): ActionResult
    {
        return ActionResult::make()->toast($message, $tone)->withDedicatedAudit();
    }
}
