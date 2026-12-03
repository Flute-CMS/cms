<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Data;

/** One row: players right now across every enabled server (same live query as `servers`). */
final class PlayersOnlineSource implements ComponentSource
{
    private const SERVERS_CAP = 50;

    public function key(): string
    {
        return 'players_online';
    }

    public function label(): string
    {
        return 'Players online';
    }

    public function description(): string
    {
        return 'ONE row: total players online now across all enabled servers, their total slots, servers up / total';
    }

    public function params(): array
    {
        return ['game' => 'count only servers of this game id (the server\'s "mod")'];
    }

    public function fields(): array
    {
        return ['players', 'max_players', 'servers_online', 'servers'];
    }

    public function rows(array $params, int $limit): array
    {
        $servers = ServersSource::live($params['game'] ?? '', self::SERVERS_CAP);

        return [[
            'players' => array_sum(array_column($servers, 'players')),
            'max_players' => array_sum(array_column($servers, 'max_players')),
            'servers_online' => count(array_filter(array_column($servers, 'online'))),
            'servers' => count($servers),
        ]];
    }
}
