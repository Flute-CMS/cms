<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Events;

use DateTimeImmutable;

/**
 * Fired after the session row is committed, inside the plugin's request:
 * a listener stays fast and idempotent by `sessionId`, heavy work goes to the queue.
 */
final class PlayerSessionStarted
{
    public const NAME = 'flute.player.session_started';

    public function __construct(
        public readonly int $sessionId,
        public readonly int $playerId,
        public readonly int $serverId,
        public readonly DateTimeImmutable $startedAt,
    ) {
    }
}
