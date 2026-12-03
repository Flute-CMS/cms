<?php

declare(strict_types = 1);

namespace Flute\Core\Queue\Jobs;

use Symfony\Contracts\EventDispatcher\Event;

/**
 * Generic carrier for outbox events without a rehydrator; lives here so the relay has one dependency-free object.
 */
final class OutboxDomainEvent extends Event
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public readonly string $name,
        public readonly array $payload,
    ) {
    }
}
