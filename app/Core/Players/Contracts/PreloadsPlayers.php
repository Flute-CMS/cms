<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Contracts;

use Flute\Core\Database\Entities\Player;

/**
 * Optional, beside {@see PlayerHeaderBadge} or {@see PlayerCardLine}: a list of players
 * (a server window, a top) is announced once before the per-player calls, so the provider
 * loads what it needs for all of them in one query and answers each call from memory.
 * Without it the provider is simply asked player by player, as before.
 */
interface PreloadsPlayers
{
    /** @param list<Player> $players stored players, each with an id */
    public function preload(array $players): void;
}
