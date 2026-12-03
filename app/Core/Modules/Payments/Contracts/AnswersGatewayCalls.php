<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Contracts;

use Flute\Core\Modules\Payments\Exceptions\InvalidNotification;
use Flute\Core\Modules\Payments\Exceptions\RetryLater;
use Flute\Core\Modules\Payments\Gateway\GatewayContext;
use Flute\Core\Modules\Payments\Gateway\GatewayDesk;
use Flute\Core\Modules\Payments\Gateway\Notification;
use Symfony\Component\HttpFoundation\Response;

/**
 * A gateway that asks the site questions («may this be paid?», «reserve», «confirm», «cancel») instead of sending notifications.
 * It arrives on the same webhook after the same checks; parse() is not called and the driver writes the whole answer.
 */
interface AnswersGatewayCalls
{
    /**
     * Verify the caller first ({@see GatewayDesk::refuse()} when it fails, then answer in the
     * gateway's error format), then answer. Money moves only through {@see GatewayDesk::apply()}.
     *
     * @throws InvalidNotification nothing proves the request: core answers 400 and counts it
     * @throws RetryLater core answers 503
     */
    public function answer(Notification $notification, GatewayContext $ctx, GatewayDesk $desk): Response;
}
