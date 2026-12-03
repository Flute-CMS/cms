<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Events;

use Flute\Core\Players\PlayerService;
use Throwable;

/**
 * A game identity is now linked to a site account; the link is committed. Merges use {@see PlayerMerged}.
 */
final class PlayerLinked
{
    public const NAME = 'flute.player.linked';

    /** @param string $identityType type of the game identity (`steam`, `minecraft`, …) */
    public function __construct(
        public readonly int $playerId,
        public readonly int $userId,
        public readonly string $identityType,
    ) {
    }

    /** Fail-soft: the link is stored, a listener must not undo it. Call it outside any transaction. */
    public static function announce(self $event): void
    {
        PlayerService::forgetLinkedUsers();

        try {
            events()->dispatch($event, self::NAME);
        } catch (Throwable $e) {
            logs()->warning('Player link listener failed for player #' . $event->playerId . ': ' . $e->getMessage());
        }
    }
}
