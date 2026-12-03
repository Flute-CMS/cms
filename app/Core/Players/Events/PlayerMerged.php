<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Events;

/**
 * Fired inside the merge transaction: every module with player-keyed rows must repoint them loser to winner.
 * A listener that throws rolls the whole merge back; a half-merged player is worse than no merge.
 */
final class PlayerMerged
{
    public const NAME = 'flute.player.merged';

    public function __construct(
        public readonly int $winnerId,
        public readonly int $loserId,
        public readonly int $mergeId,
    ) {
    }
}
