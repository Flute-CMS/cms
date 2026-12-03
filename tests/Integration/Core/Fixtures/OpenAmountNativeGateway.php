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
use Flute\Core\Modules\Payments\Gateway\PaymentRequest;

/** A gateway that learns the sum after the payment (goods valued by it) and may take a payment back later. */
final class OpenAmountNativeGateway extends AbstractGatewayDriver
{
    public const ID = 'OpenAmountNative';

    public function definition(): GatewayDefinition
    {
        return GatewayDefinition::make(self::ID)
            ->chargesStartCurrency()
            ->openAmount()
            ->fields(Field::secret('secret')->required())
            ->payerFields(Field::text('steamId')->prefill(Field::STEAM_ID));
    }

    public function start(PaymentRequest $payment, GatewayContext $ctx): Checkout
    {
        return Checkout::redirect(
            'https://pay.example.test/?'
                . http_build_query([
                    'o' => $payment->transactionId,
                    'min' => $payment->amount->decimal(),
                    'steam' => $payment->payer['steamId'] ?? '',
                ]),
        );
    }

    public function parse(Notification $notification, GatewayContext $ctx): ?GatewayEvent
    {
        $tx = (string) $notification->input('tx');
        $amount = (string) $notification->input('amount');
        $notification->requireSignature(
            self::sign($tx, $amount, $ctx->settings->string('secret')),
            $notification->input('sign'),
        );

        return $notification->input('rollback') !== null
            ? GatewayEvent::disputeLost($tx, 'rollback:' . $tx, reason: 'trade_rollback')
            : GatewayEvent::paid($tx, $amount);
    }

    public static function sign(string $tx, string $amount, string $secret): string
    {
        return md5($tx . ':' . $amount . ':' . $secret);
    }
}
