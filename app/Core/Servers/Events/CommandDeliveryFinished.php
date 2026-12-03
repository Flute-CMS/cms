<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Events;

/**
 * A delivery reached a terminal status. Dispatched once per row, after the status
 * is committed — inside the plugin's request or the cron tick, so listeners filter
 * by `source`, stay fast and are idempotent by `deliveryId`.
 */
final class CommandDeliveryFinished
{
    public const NAME = 'flute.server.delivery_finished';

    public function __construct(
        public readonly int $deliveryId,
        public readonly int $serverId,
        public readonly string $source,
        public readonly ?string $dedupeKey,
        public readonly string $action,
        public readonly string $status,
        public readonly ?string $reason,
        public readonly ?int $playerId,
    ) {
    }
}
