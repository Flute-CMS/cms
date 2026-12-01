<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Events;

/**
 * Fired inside the unmerge transaction. Module data created AFTER the merge
 * stays with the winner; listeners repoint only the rows attributable to the restored player via the snapshot.
 */
final class PlayerUnmerged
{
    public const NAME = 'flute.player.unmerged';

    public function __construct(
        public readonly int $winnerId,
        public readonly int $restoredId,
        public readonly int $mergeId,
    ) {
    }
}
