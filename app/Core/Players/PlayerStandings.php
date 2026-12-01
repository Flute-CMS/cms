<?php

declare(strict_types = 1);

namespace Flute\Core\Players;

use Flute\Core\Players\Contracts\PlayerStanding;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;

/**
 * The bans every registered {@see PlayerStanding} knows of, merged. With no provider
 * installed nobody is banned.
 */
final class PlayerStandings
{
    public function __construct(
        private readonly SurfaceRegistry $surfaces,
    ) {
    }

    /**
     * @param list<int> $playerIds
     *
     * @return array<int, list<int>> player id → server ids, `[0]` = banned on every server
     */
    public function bannedOn(array $playerIds): array
    {
        $playerIds = array_values(array_unique(array_map('intval', $playerIds)));
        if ($playerIds === []) {
            return [];
        }

        $banned = [];
        foreach ($this->surfaces->providersAs(SurfaceKeys::PLAYER_STANDING, PlayerStanding::class) as $provider) {
            foreach ($provider->bannedOn($playerIds) as $playerId => $servers) {
                if (in_array((int) $playerId, $playerIds, true) && $servers !== []) {
                    $banned[(int) $playerId] = array_merge(
                        $banned[(int) $playerId] ?? [],
                        array_map('intval', $servers),
                    );
                }
            }
        }

        foreach ($banned as $playerId => $servers) {
            $servers = array_values(array_unique($servers));
            sort($servers);
            $banned[$playerId] = in_array(PlayerStanding::EVERYWHERE, $servers, true)
                ? [PlayerStanding::EVERYWHERE]
                : $servers;
        }

        return $banned;
    }

    /** @param array<int, list<int>> $banned what bannedOn() answered */
    public static function holds(array $banned, int $playerId, int $serverId): bool
    {
        $servers = $banned[$playerId] ?? [];

        return in_array(PlayerStanding::EVERYWHERE, $servers, true) || in_array($serverId, $servers, true);
    }
}
