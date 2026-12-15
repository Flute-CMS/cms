<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink;

use Flute\Core\Cache\CacheKeys;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\Support\RequestMemo;
use Throwable;

/**
 * Last heartbeat of each linked server, kept in cache for 3× the sync interval.
 * Absent state = the plugin is not talking to us right now.
 *
 * Shape: {at, interval, platform{game,software,plugin,actions[],groups[]|null,link,menu{}|null}, uptime,
 * max_players, metrics{}, match{id, map, started_at, round, teams[{key,name,score}]}|null, players[{identity{type,value}, name, ping, groups[], stats{}, extra{}}],
 * refused (players of the last full sync the auth mode turned away)}
 */
final class LinkLiveState
{
    /** @return array<string, mixed>|null */
    public static function get(int $serverId): ?array
    {
        try {
            $state = cache()->get(CacheKeys::linkServer($serverId));
        } catch (Throwable) {
            return null;
        }

        return is_array($state) ? $state : null;
    }

    /** Whether a server of one of these games has its plugin talking now; every caller shares one read of the servers. */
    public static function anyOnline(string ...$mods): bool
    {
        foreach (self::serverMods() as $id => $mod) {
            if (in_array($mod, $mods, true) && self::get($id) !== null) {
                return true;
            }
        }

        return false;
    }

    /** The first server of one of these games, from the same read as anyOnline(). */
    public static function firstServer(string ...$mods): ?int
    {
        foreach (self::serverMods() as $id => $mod) {
            if (in_array($mod, $mods, true)) {
                return $id;
            }
        }

        return null;
    }

    /** @return array<int, string> */
    private static function serverMods(): array
    {
        return RequestMemo::remember('gamelink.server_mods', 0, static function (): array {
            $out = [];
            foreach (Server::query()->fetchAll() as $server) {
                if ($server instanceof Server) {
                    $out[$server->id] = (string) $server->mod;
                }
            }

            return $out;
        });
    }

    /** @param array<string, mixed> $state */
    public static function put(int $serverId, array $state): void
    {
        $ttl = 3 * max(30, (int) ( $state['interval'] ?? 30 ));

        try {
            cache()->set(CacheKeys::linkServer($serverId), $state, $ttl);
        } catch (Throwable $e) {
            logs()->warning('gamelink.state.write_failed', ['server' => $serverId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * @param array<string, mixed>|null $state
     * @return list<string>
     */
    public static function onlineValues(?array $state): array
    {
        return array_values(array_filter(array_map(
            static fn(array $p): ?string => $p['identity']['value'] ?? null,
            array_filter((array) ( $state['players'] ?? [] ), 'is_array'),
        )));
    }

    /** @return list<string> action names the plugin reported (`raw` = console commands) */
    public static function actions(int $serverId): array
    {
        return array_values((array) ( self::get($serverId)['platform']['actions'] ?? [] ));
    }

    /**
     * Values the server takes as `group.add`'s group right now — a hint for pickers,
     * never a gate. Null = the plugin does not report them (or is silent), [] = it has none.
     *
     * @return list<string>|null
     */
    public static function groups(int $serverId): ?array
    {
        $groups = self::get($serverId)['platform']['groups'] ?? null;

        return is_array($groups) ? array_values($groups) : null;
    }

    /**
     * Players of the last full sync by team key (`ct`, `t`, a team name). Empty when
     * the plugin does not report teams.
     *
     * @return array<string, list<IdentityRef>>
     */
    public static function teams(int $serverId): array
    {
        $teams = [];
        foreach ((array) ( self::get($serverId)['players'] ?? [] ) as $player) {
            $team = $player['stats']['team'] ?? null;
            if (is_string($team) && $team !== '' && isset($player['identity']['type'], $player['identity']['value'])) {
                $teams[$team][] = new IdentityRef(
                    (string) $player['identity']['type'],
                    (string) $player['identity']['value'],
                );
            }
        }

        return $teams;
    }

    /**
     * The match the plugin reports right now (`id` is new on every map start), or
     * null: no match, a plugin that does not report one, or a silent server.
     *
     * @return array<string, mixed>|null {id, map?, started_at?, round?, teams[{key, name, score}]}
     */
    public static function match(int $serverId): ?array
    {
        $match = self::get($serverId)['match'] ?? null;

        return is_array($match) && isset($match['id']) ? $match : null;
    }

    /**
     * Ask for a short sync cycle for $ttl seconds; calling again extends it. The
     * term is mandatory: a forgotten hot server must not cost 20 requests a minute forever.
     */
    public static function hot(int $serverId, int $interval = 3, int $ttl = 120): void
    {
        try {
            cache()->set(
                CacheKeys::linkServer($serverId) . '.hot',
                max((int) config('gamelink.hot_min_interval', 2), $interval),
                max(1, $ttl),
            );
        } catch (Throwable $e) {
            logs()->warning('gamelink.state.write_failed', ['server' => $serverId, 'error' => $e->getMessage()]);
        }
    }

    public static function hotInterval(int $serverId): ?int
    {
        try {
            $interval = cache()->get(CacheKeys::linkServer($serverId) . '.hot');
        } catch (Throwable) {
            return null;
        }

        return is_int($interval) && $interval > 0 ? $interval : null;
    }

    /** @return array<string, mixed>|null menu renderer capabilities, null = cannot render a menu */
    public static function menu(int $serverId): ?array
    {
        $menu = self::get($serverId)['platform']['menu'] ?? null;

        return is_array($menu) ? $menu : null;
    }

    /** Heartbeat as a query result, so monitoring shows linked servers without a UDP query. */
    public static function queryResult(int $serverId): ?QueryResult
    {
        $state = self::get($serverId);
        if ($state === null) {
            return null;
        }

        $metrics = (array) ( $state['metrics'] ?? [] );
        $result = new QueryResult();
        $result->online = true;
        $result->players = count((array) ( $state['players'] ?? [] ));
        $result->maxPlayers = (int) ( $state['max_players'] ?? 0 );
        $result->hostname = isset($metrics['hostname']) ? (string) $metrics['hostname'] : null;
        $result->map = isset($metrics['map']) ? (string) $metrics['map'] : null;
        $result->version = isset($metrics['version']) ? (string) $metrics['version'] : null;
        $result->game = isset($state['platform']['game']) ? (string) $state['platform']['game'] : null;
        $result->playersData = array_map(static fn(array $p): array => [
            'name' => (string) ( $p['name'] ?? '' ),
            'score' => (int) ( $p['stats']['score'] ?? 0 ),
            'time' => (float) ( $p['stats']['connected_seconds'] ?? 0 ),
        ], array_values(array_filter((array) ( $state['players'] ?? [] ), 'is_array')));
        $result->additional = ['source' => 'link', 'metrics' => $metrics, 'uptime' => $state['uptime'] ?? null];

        return $result;
    }
}
