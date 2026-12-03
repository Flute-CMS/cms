<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Events;

use DateTimeImmutable;

/**
 * Fired after the closed session and its totals are committed. `seconds` is
 * counted by the site clock; `reason` is quit | sync | stale | merge.
 */
final class PlayerSessionEnded
{
    public const NAME = 'flute.player.session_ended';

    public function __construct(
        public readonly int $sessionId,
        public readonly int $playerId,
        public readonly int $serverId,
        public readonly int $seconds,
        public readonly DateTimeImmutable $startedAt,
        public readonly DateTimeImmutable $endedAt,
        public readonly string $reason,
    ) {
    }
}
