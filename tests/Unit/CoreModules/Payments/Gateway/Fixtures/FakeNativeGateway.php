<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures;

use Closure;
use Flute\Core\Modules\Payments\Gateway\AbstractGatewayDriver;
use Flute\Core\Modules\Payments\Gateway\Checkout;
use Flute\Core\Modules\Payments\Gateway\Field;
use Flute\Core\Modules\Payments\Gateway\GatewayContext;
use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Core\Modules\Payments\Gateway\Notification;
use Flute\Core\Modules\Payments\Gateway\PaymentRequest;
use Flute\Core\Surfaces\Attributes\PaymentGatewayDriver;

/**
 * Signs like a real gateway: md5("{tx}:{amount}:{secret}") in `sign`.
 */
#[PaymentGatewayDriver]
class FakeNativeGateway extends AbstractGatewayDriver
{
    public ?GatewayDefinition $definition = null;

    /** @var null|Closure(Notification, GatewayContext): ?GatewayEvent */
    public ?Closure $parser = null;

    /** @var null|Closure(PaymentRequest, GatewayContext): Checkout */
    public ?Closure $starter = null;

    public ?PaymentRequest $started = null;

    public function definition(): GatewayDefinition
    {
        return (
            $this->definition ?? GatewayDefinition::make('FakeNative')
                ->fields(Field::secret('secret'))
                ->ack('YES')
                ->chargesStartCurrency()
        );
    }

    public function start(PaymentRequest $payment, GatewayContext $ctx): Checkout
    {
        $this->started = $payment;

        return $this->starter !== null
            ? ( $this->starter )($payment, $ctx)
            : Checkout::redirect('https://pay.example.test/?o=' . $payment->transactionId);
    }

    public function parse(Notification $notification, GatewayContext $ctx): ?GatewayEvent
    {
        $notification->requireSignature(
            self::sign(
                (string) $notification->input('tx'),
                (string) $notification->input('amount'),
                $ctx->settings->string('secret'),
            ),
            $notification->input('sign'),
        );

        if ($this->parser !== null) {
            return ( $this->parser )($notification, $ctx);
        }

        // Lets a separate worker process (no closure to hand over) report a running refund total.
        if ($notification->input('kind') === 'total') {
            return GatewayEvent::refundedTotal(
                $notification->input('tx'),
                Money::ofMajor((string) $notification->input('amount'), 'RUB'),
            );
        }

        return GatewayEvent::paid($notification->input('tx'), (string) $notification->input('amount'));
    }

    public static function sign(string $tx, string $amount, string $secret): string
    {
        return md5($tx . ':' . $amount . ':' . $secret);
    }
}
