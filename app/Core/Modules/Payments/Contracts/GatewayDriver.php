<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Contracts;

use Flute\Core\Modules\Payments\Exceptions\GatewayException;
use Flute\Core\Modules\Payments\Exceptions\InvalidNotification;
use Flute\Core\Modules\Payments\Exceptions\RetryLater;
use Flute\Core\Modules\Payments\Gateway\Checkout;
use Flute\Core\Modules\Payments\Gateway\GatewayContext;
use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\Notification;
use Flute\Core\Modules\Payments\Gateway\PaymentRequest;
use Flute\Core\Modules\Payments\Gateway\WebhookOutcome;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stateless between calls: settings and addresses arrive in the context; nothing touches the database.
 */
interface GatewayDriver
{
    /** Plain data, called often: no database, no network. */
    public function definition(): GatewayDefinition;

    /**
     * Start a payment. May call the gateway API.
     *
     * @throws GatewayException a refusal the payer may read (message already translated)
     */
    public function start(PaymentRequest $payment, GatewayContext $ctx): Checkout;

    /**
     * Verifies and decodes a webhook or payer return; a gateway that does not sign must confirm the state
     * through its API here. Null = authentic but irrelevant; core answers "accepted".
     *
     * @throws InvalidNotification signature, address or format did not match — nothing is applied
     * @throws RetryLater the gateway must deliver again later
     */
    public function parse(Notification $notification, GatewayContext $ctx): ?GatewayEvent;

    /**
     * The answer to the gateway, in its own format. From the intake `$outcome->context`
     * carries the gateway's settings, for an answer signed with its key.
     */
    public function acknowledge(Notification $notification, WebhookOutcome $outcome): Response;
}
