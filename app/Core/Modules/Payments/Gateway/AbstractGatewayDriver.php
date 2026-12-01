<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use Flute\Core\Modules\Payments\Contracts\GatewayDriver;
use Symfony\Component\HttpFoundation\Response;

abstract class AbstractGatewayDriver implements GatewayDriver
{
    public function acknowledge(Notification $notification, WebhookOutcome $outcome): Response
    {
        return self::defaultAcknowledgement($this->definition(), $outcome);
    }

    /** The reason of a refusal is never sent to the gateway. */
    final public static function defaultAcknowledgement(
        GatewayDefinition $definition,
        WebhookOutcome $outcome,
    ): Response {
        return match ($outcome->status) {
            OutcomeStatus::Rejected => new Response('rejected', 400, ['Content-Type' => 'text/plain']),
            OutcomeStatus::Retry => new Response('retry', 503, ['Content-Type' => 'text/plain']),
            default => new Response($definition->ackBody, $definition->ackStatus, [
                'Content-Type' => $definition->ackContentType,
            ]),
        };
    }
}
