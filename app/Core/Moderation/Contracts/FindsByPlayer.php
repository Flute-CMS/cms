<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Contracts;

use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Players\Actor;

/**
 * An {@see InboxSource} that can tell which of its waiting records are about one player.
 * Optional: without it the queue stays out of the player's "open records".
 */
interface FindsByPlayer
{
    /**
     * Runs whenever a moderator opens a record or a player: keep it cheap.
     *
     * @return list<InboxItem>
     */
    public function forPlayer(int $playerId, Actor $actor): array;
}
