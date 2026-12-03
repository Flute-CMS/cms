<?php

declare(strict_types = 1);

namespace Flute\Core\Webhooks\Events;

/**
 * Every catalogue event heard in-process, with the payload subscriptions get, whether webhooks are on or not.
 */
final class WebhookEventFired
{
    public const NAME = 'flute.webhook.fired';

    /** @param array<string, mixed> $payload */
    public function __construct(
        public readonly string $event,
        public readonly array $payload,
    ) {
    }
}
