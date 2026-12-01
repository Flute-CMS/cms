<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

use Flute\Core\Modules\Payments\Gateway\AbstractGatewayDriver;
use Flute\Core\Modules\Payments\Gateway\Checkout;
use Flute\Core\Modules\Payments\Gateway\Field;
use Flute\Core\Modules\Payments\Gateway\GatewayContext;
use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\Notification;
use Flute\Core\Modules\Payments\Gateway\PaymentMethod;
use Flute\Core\Modules\Payments\Gateway\PaymentRequest;

/** A gateway whose page can be opened on one of its payment methods; `start()` names the one it was handed. */
final class MethodsNativeGateway extends AbstractGatewayDriver
{
    public const ID = 'MethodsNative';

    public function definition(): GatewayDefinition
    {
        return GatewayDefinition::make(self::ID)
            ->methods(
                'card',
                PaymentMethod::make('card', 'lk.method.card')->limits('10'),
                PaymentMethod::make('fast', 'lk.method.sbp')->currencies('XTS'),
                PaymentMethod::make('wallet', 'Wallet')->limits(null, '500'),
            )
            ->chargesStartCurrency()
            ->fields(Field::secret('secret')->required());
    }

    public function start(PaymentRequest $payment, GatewayContext $ctx): Checkout
    {
        return Checkout::redirect(
            'https://pay.example.test/?'
                . http_build_query([
                    'o' => $payment->transactionId,
                    'm' => $payment->method ?? '',
                ]),
        );
    }

    public function parse(Notification $notification, GatewayContext $ctx): ?GatewayEvent
    {
        $tx = (string) $notification->input('tx');
        $amount = (string) $notification->input('amount');
        $via = (string) $notification->input('via');
        $notification->requireSignature(
            md5($tx . ':' . $amount . ( $via === '' ? '' : ':' . $via ) . ':' . $ctx->settings->string('secret')),
            $notification->input('sign'),
        );

        return GatewayEvent::paid($tx, $amount)->paidVia($via);
    }
}
