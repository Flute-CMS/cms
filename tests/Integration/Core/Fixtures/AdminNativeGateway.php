<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

use Closure;
use Flute\Core\Modules\Payments\Contracts\ChecksCredentials;
use Flute\Core\Modules\Payments\Gateway\AbstractGatewayDriver;
use Flute\Core\Modules\Payments\Gateway\Checkout;
use Flute\Core\Modules\Payments\Gateway\Field;
use Flute\Core\Modules\Payments\Gateway\GatewayContext;
use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\Notification;
use Flute\Core\Modules\Payments\Gateway\PaymentRequest;

/**
 * Gateway driver as the admin sees it: declared settings (the secret is named pin, so nothing recognises it), two currencies.
 */
final class AdminNativeGateway extends AbstractGatewayDriver implements ChecksCredentials
{
    public const ID = 'AdminNative';

    /** @var null|Closure(GatewayContext): ?string */
    public static ?Closure $check = null;

    public static int $checks = 0;

    public function definition(): GatewayDefinition
    {
        return GatewayDefinition::make(self::ID)
            ->name('Admin Native Pay')
            ->docs('https://docs.example.test/keys')
            ->currencies('RUB', 'USD')
            ->acceptsGet()
            ->fields(
                Field::text('merchant')->required(),
                Field::secret('pin')->required(),
                Field::number('retries'),
                Field::select('algo', ['md5' => 'adminnative.algo.md5', 'sha256' => 'adminnative.algo.sha256']),
            );
    }

    public function start(PaymentRequest $payment, GatewayContext $ctx): Checkout
    {
        return Checkout::redirect('https://pay.example.test/?o=' . $payment->transactionId);
    }

    public function parse(Notification $notification, GatewayContext $ctx): ?GatewayEvent
    {
        return GatewayEvent::paid($notification->input('tx'), (string) $notification->input('amount'));
    }

    public function check(GatewayContext $ctx): ?string
    {
        self::$checks++;

        return self::$check !== null ? ( self::$check )($ctx) : null;
    }
}
