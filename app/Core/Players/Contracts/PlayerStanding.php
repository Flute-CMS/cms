<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Contracts;

/**
 * Where players are banned right now, for lists that must leave them out (tops, leaderboards).
 * Registered under {@see \Flute\Core\Surfaces\SurfaceKeys::PLAYER_STANDING}.
 */
interface PlayerStanding
{
    public const EVERYWHERE = 0;

    /**
     * One query for the whole list, no query per player.
     *
     * @param list<int> $playerIds
     *
     * @return array<int, list<int>> player id → ids of the servers the ban holds on; `0` = on every
     *                               server. A player with no active ban is absent.
     */
    public function bannedOn(array $playerIds): array;
}
