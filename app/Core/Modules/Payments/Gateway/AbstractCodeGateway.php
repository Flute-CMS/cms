<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use Flute\Core\Modules\Payments\Exceptions\GatewayException;
use Flute\Core\Modules\Payments\Exceptions\InvalidNotification;
use Flute\Core\Modules\Payments\Services\CodeRedemption;

/**
 * A gateway that sells prepaid codes: the payer types a code on the site and the gateway says what it is worth.
 * No notification pays an invoice: CodeRedemption asks redeem(), opens the invoice for that sum and credits it once.
 */
abstract class AbstractCodeGateway extends AbstractGatewayDriver
{
    /**
     * Ask the gateway about a code the payer typed (spaces already removed). The gateway marks it used.
     *
     * @return Money what the code is worth, in codeCurrency() — credited by the currency's rate, like any payment
     * @throws GatewayException the code is not valid, or the gateway did not answer (message already translated)
     */
    abstract public function redeem(string $code, GatewayContext $ctx): Money;

    /**
     * The ISO currency of every code; core checks it is bound to the gateway, so a code is never taken without an invoice.
     */
    abstract public function codeCurrency(GatewayContext $ctx): string;

    /** Where the payer buys a code, shown in a frame above the code field; null when sold elsewhere. */
    public function codeShop(GatewayContext $ctx): ?string
    {
        return null;
    }

    /** An invoice made in the top-up window leads to the code page: the code decides the sum, not the form. */
    final public function start(PaymentRequest $payment, GatewayContext $ctx): Checkout
    {
        return Checkout::redirect(CodeRedemption::pageUrl($ctx->gatewayId));
    }

    public function parse(Notification $notification, GatewayContext $ctx): ?GatewayEvent
    {
        throw new InvalidNotification('A code gateway sends no notifications');
    }
}
