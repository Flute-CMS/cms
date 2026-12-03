<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Drivers;

use Flute\Core\ServerQuery\QueryDriverInterface;
use Flute\Core\ServerQuery\QueryFailure;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\ServerQuery\Support\GameText;
use Flute\Core\ServerQuery\Transport\HostLookup;
use Flute\Core\ServerQuery\Transport\HttpJson;
use Flute\Core\ServerQuery\Transport\UdpSocket;

/**
 * FiveM / RedM (cfx.re): `/dynamic.json`, `/info.json` and `/players.json` over HTTP on the game port; when
 * the HTTP side is closed or proxied away, the Quake-style UDP `getinfo` on the same port.
 *
 * @link https://docs.fivem.net/docs/server-manual/proxy-setup/
 */
class FiveMQueryDriver implements QueryDriverInterface
{
    private const OOB = "\xFF\xFF\xFF\xFF";

    public function query(string $ip, int $port, int $timeout = 3, array $settings = []): QueryResult
    {
        $base = 'http://' . HostLookup::bracket($ip) . ':' . $port;

        try {
            $dynamic = HttpJson::request($base . '/dynamic.json', $timeout);
        } catch (QueryFailure $e) {
            if ($e->reason === QueryResult::ERROR_CLOSED) {
                throw $e;
            }

            return self::parseInfoResponse(UdpSocket::open($ip, $port, $timeout)->request(self::OOB
            . 'getinfo flute', static fn(string $p): bool => str_starts_with($p, self::OOB . 'infoResponse')));
        }

        $info = self::optional($base . '/info.json', $timeout);
        $players = self::optional($base . '/players.json', $timeout);

        return self::parse($dynamic, $info, $players);
    }

    /**
     * @param array<array-key, mixed> $dynamic
     * @param array<array-key, mixed> $info
     * @param array<array-key, mixed> $players
     */
    public static function parse(array $dynamic, array $info = [], array $players = []): QueryResult
    {
        if (!isset($dynamic['hostname']) && !isset($dynamic['clients'])) {
            throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
        }

        $vars = is_array($info['vars'] ?? null) ? $info['vars'] : [];
        $result = new QueryResult();
        $result->online = true;
        $result->hostname = GameText::strip((string) ( $vars['sv_projectName'] ?? $dynamic['hostname'] ?? '' ));
        $result->players = (int) ( $dynamic['clients'] ?? 0 );
        $result->maxPlayers = (int) ( $dynamic['sv_maxclients'] ?? $vars['sv_maxClients'] ?? 0 );
        $result->map = isset($dynamic['mapname']) ? (string) $dynamic['mapname'] : null;
        $result->mode = isset($dynamic['gametype']) ? (string) $dynamic['gametype'] : null;
        $result->version = isset($info['version']) ? (string) $info['version'] : null;
        $result->game = ( $vars['gamename'] ?? 'gta5' ) === 'rdr3' ? 'redm' : 'fivem';
        $result->tags = GameText::tags((string) ( $vars['tags'] ?? '' ));

        foreach (array_is_list($players) ? $players : [] as $player) {
            if (is_array($player) && ( $player['name'] ?? '' ) !== '') {
                $result->playersData[] = [
                    'name' => GameText::strip((string) $player['name']),
                    'score' => 0,
                    'time' => (float) ( $player['ping'] ?? 0 ),
                ];
            }
        }

        $result->additional = [
            'vars' => array_diff_key($vars, array_flip(['banner_connecting', 'banner_detail'])),
            'resources' => count(is_array($info['resources'] ?? null) ? $info['resources'] : []),
            'enhanced_host_support' => $info['enhancedHostSupport'] ?? null,
        ];

        return $result;
    }

    /** UDP `infoResponse`: `\hostname\…\clients\…\sv_maxclients\…\gametype\…\mapname\…\iv\…`. */
    public static function parseInfoResponse(string $packet): QueryResult
    {
        if (!str_starts_with($packet, self::OOB . 'infoResponse')) {
            throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
        }

        $vars = Quake3QueryDriver::keyValues((string) strstr($packet, '\\'));

        $result = new QueryResult();
        $result->online = true;
        $result->hostname = GameText::strip($vars['hostname'] ?? '');
        $result->players = (int) ( $vars['clients'] ?? 0 );
        $result->maxPlayers = (int) ( $vars['sv_maxclients'] ?? 0 );
        $result->map = $vars['mapname'] ?? null;
        $result->mode = $vars['gametype'] ?? null;
        $result->game = ( $vars['gamename'] ?? 'gta5' ) === 'rdr3' ? 'redm' : 'fivem';
        $result->additional = $vars;

        return $result;
    }

    /** @return array<array-key, mixed> */
    private static function optional(string $url, int $timeout): array
    {
        try {
            return HttpJson::request($url, $timeout);
        } catch (QueryFailure) {
            return [];
        }
    }
}
