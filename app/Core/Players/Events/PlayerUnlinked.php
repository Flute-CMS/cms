<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Events;

use Flute\Core\Players\PlayerService;
use Throwable;

/**
 * A game identity was taken off a site account; the row is already gone. What the player earned while linked
 * stays with the account's player; the identity starts a new player the next time it is seen.
 */
final class PlayerUnlinked
{
    public const NAME = 'flute.player.unlinked';

    /**
     * @param int $playerId the account's player that held the identity
     * @param string $identityValue the identity's external id, normalized (SteamID64, dashed UUID, …)
     */
    public function __construct(
        public readonly int $playerId,
        public readonly int $userId,
        public readonly string $identityType,
        public readonly string $identityValue,
    ) {
    }

    /** Fail-soft: the unlink is stored, a listener must not undo it. Call it outside any transaction. */
    public static function announce(self $event): void
    {
        PlayerService::forgetLinkedUsers();

        try {
            events()->dispatch($event, self::NAME);
        } catch (Throwable $e) {
            logs()->warning('Player unlink listener failed for player #' . $event->playerId . ': ' . $e->getMessage());
        }
    }
}
