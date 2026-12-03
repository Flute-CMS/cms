<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Events;

use DateTimeImmutable;

/** A plugin reported the end of a round (`round.end`); `scores` is team key => score. */
final class MatchRoundEnded
{
    public const NAME = 'flute.match.round_ended';

    /** @param array<string, int> $scores */
    public function __construct(
        public readonly int $serverId,
        public readonly string $winner,
        public readonly array $scores,
        public readonly ?string $matchId,
        public readonly ?int $round,
        public readonly ?string $map,
        public readonly DateTimeImmutable $at,
    ) {
    }
}
