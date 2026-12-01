<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Data;

use Flute\Core\Database\Entities\User;

/** One row of site counters: members (hidden and temporary ones are not counted) and the live server totals. */
final class SiteStatsSource implements ComponentSource
{
    private const SERVERS_CAP = 50;

    public function key(): string
    {
        return 'site_stats';
    }

    public function label(): string
    {
        return 'Site counters';
    }

    public function description(): string
    {
        return 'ONE row of site counters: registered members, members online now, members registered today, enabled servers / servers up, players on them now and their total slots';
    }

    public function params(): array
    {
        return [];
    }

    public function fields(): array
    {
        return [
            'users_total',
            'users_online',
            'users_today',
            'servers',
            'servers_online',
            'players_online',
            'max_players',
        ];
    }

    public function rows(array $params, int $limit): array
    {
        $servers = ServersSource::live('', self::SERVERS_CAP);

        return [[
            'users_total' => self::users(),
            'users_online' => self::users('last_logged', new \DateTimeImmutable(UsersOnlineSource::WINDOW)),
            'users_today' => self::users('createdAt', new \DateTimeImmutable('today')),
            'servers' => count($servers),
            'servers_online' => count(array_filter(array_column($servers, 'online'))),
            'players_online' => array_sum(array_column($servers, 'players')),
            'max_players' => array_sum(array_column($servers, 'max_players')),
        ]];
    }

    private static function users(string $column = '', ?\DateTimeImmutable $since = null): int
    {
        $query = User::query()->where('hidden', false)->where('isTemporary', false);

        if ($since !== null) {
            $query->where($column, '>=', $since);
        }

        return $query->count();
    }
}
