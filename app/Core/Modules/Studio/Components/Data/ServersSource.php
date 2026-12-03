<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Data;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\Entities\Server;
use Flute\Core\ServerQuery\CachedServerQuery;
use Flute\Core\Servers\ConnectAddresses;

/**
 * Enabled servers with live status: name, address, online, players, map. Never rcon or panel data.
 */
final class ServersSource implements ComponentSource
{
    public function key(): string
    {
        return 'servers';
    }

    public function label(): string
    {
        return 'Servers';
    }

    public function description(): string
    {
        return 'enabled game servers with live status (online "1" or ""; checking "1" while the status is not known yet, show it as neither up nor down; players/max_players, map); link = steam://connect for Steam games, else ""; addresses = every connect address, comma-separated, the primary first';
    }

    public function params(): array
    {
        return ['game' => 'only servers of this game id (the server\'s "mod", e.g. 730, minecraft)'];
    }

    public function fields(): array
    {
        return ['title', 'address', 'online', 'checking', 'players', 'max_players', 'map', 'game', 'link', 'addresses'];
    }

    public function rows(array $params, int $limit): array
    {
        return self::live($params['game'] ?? '', $limit);
    }

    /**
     * With `$ids`: only those enabled servers, in the order of `$ids` (`$limit` still caps).
     *
     * @param list<int|string> $ids
     *
     * @return list<array{id: int, title: string, address: string, online: string, checking: string, players: int, max_players: int, map: string, game: string, link: string}>
     */
    public static function live(string $game, int $limit, array $ids = []): array
    {
        $ids = array_values(array_map('intval', $ids));
        $query = Server::query()->where('enabled', true)->orderBy('id', 'ASC');

        if ($ids === []) {
            $query->limit($limit);
        } else {
            $query->where('id', 'IN', new Parameter($ids));
        }

        if ($game !== '') {
            $query->where('mod', $game);
        }

        /** @var list<Server> $servers */
        $servers = array_values(array_filter($query->fetchAll(), static fn(mixed $s): bool => $s instanceof Server));

        if ($ids !== []) {
            // the SQL limit would cut by id, not by the asked order: sort first, then cap
            $rank = array_flip($ids);
            usort($servers, static fn(Server $x, Server $y): int => $rank[$x->id] <=> $rank[$y->id]);
            $servers = array_slice($servers, 0, max(0, $limit));
        }

        try {
            $service = new CachedServerQuery();
            $results = $service->forDisplay($servers);
        } catch (\Throwable) {
            $results = null; // no live status: the list still shows, offline
        }

        $out = [];

        foreach ($servers as $server) {
            // missing = another request is asking this server right now: unknown, not down
            $live = $results[$server->id] ?? null;
            $addresses = ConnectAddresses::of($server);
            $address = $addresses[0]['address'];
            $out[] = [
                'id' => $server->id,
                'title' => $server->name,
                'address' => $address,
                'online' => $live?->online ? '1' : '',
                'checking' => $live === null && $results !== null ? '1' : '',
                'players' => $live->players ?? 0,
                'max_players' => $live->maxPlayers ?? 0,
                'map' => $live->map ?? '',
                'game' => $server->mod,
                'link' => (string) ConnectAddresses::connectUrl($server->mod, $address),
                // every address a player may connect through, the primary first (rows hold scalars only)
                'addresses' => implode(', ', array_column($addresses, 'address')),
            ];
        }

        return $out;
    }
}
