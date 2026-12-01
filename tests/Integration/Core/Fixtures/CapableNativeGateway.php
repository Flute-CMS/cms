<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

use Closure;
use Flute\Core\Modules\Payments\Contracts\InitiatesRefunds;
use Flute\Core\Modules\Payments\Contracts\PollsStatus;
use Flute\Core\Modules\Payments\Gateway\AbstractGatewayDriver;
use Flute\Core\Modules\Payments\Gateway\Checkout;
use Flute\Core\Modules\Payments\Gateway\Field;
use Flute\Core\Modules\Payments\Gateway\GatewayContext;
use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\InvoiceRef;
use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Core\Modules\Payments\Gateway\Notification;
use Flute\Core\Modules\Payments\Gateway\PaymentRequest;

/**
 * Gateway whose answers the test sets; every question (payment state, refund) is recorded.
 */
final class CapableNativeGateway extends AbstractGatewayDriver implements PollsStatus, InitiatesRefunds
{
    public const ID = 'CapableNative';

    /** @var null|Closure(InvoiceRef): ?GatewayEvent */
    public static ?Closure $poll = null;

    /** @var null|Closure(InvoiceRef, Money, string): GatewayEvent */
    public static ?Closure $refund = null;

    /** @var list<InvoiceRef> */
    public static array $polled = [];

    /** @var list<array{0: InvoiceRef, 1: Money, 2: string}> */
    public static array $refunded = [];

    public function definition(): GatewayDefinition
    {
        return GatewayDefinition::make(self::ID)->fields(Field::secret('secret')->required())->pollEvery(5);
    }

    public function start(PaymentRequest $payment, GatewayContext $ctx): Checkout
    {
        return Checkout::redirect('https://pay.example.test/?o=' . $payment->transactionId)->externalId('ext-'
        . $payment->transactionId);
    }

    public function parse(Notification $notification, GatewayContext $ctx): ?GatewayEvent
    {
        $tx = (string) $notification->input('tx');
        $amount = (string) $notification->input('amount');
        $notification->requireSignature(
            self::sign($tx, $amount, $ctx->settings->string('secret')),
            $notification->input('sign'),
        );

        return $notification->input('refund') !== null
            ? GatewayEvent::refund($tx, Money::ofMajor($amount, 'RUB'), (string) $notification->input('refund'))
            : GatewayEvent::paid($tx, $amount);
    }

    public function poll(InvoiceRef $invoice, GatewayContext $ctx): ?GatewayEvent
    {
        self::$polled[] = $invoice;

        return self::$poll !== null ? ( self::$poll )($invoice) : null;
    }

    public function refund(InvoiceRef $invoice, Money $amount, string $reason, GatewayContext $ctx): GatewayEvent
    {
        self::$refunded[] = [$invoice, $amount, $reason];

        return self::$refund !== null
            ? ( self::$refund )($invoice, $amount, $reason)
            : GatewayEvent::refund($invoice->transactionId, $amount, 'rf-' . count(self::$refunded), reason: $reason);
    }

    public static function sign(string $tx, string $amount, string $secret): string
    {
        return md5($tx . ':' . $amount . ':' . $secret);
    }
}
