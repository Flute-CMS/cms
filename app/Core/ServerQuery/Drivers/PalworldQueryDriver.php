<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Drivers;

use Flute\Core\ServerQuery\GameCatalog;
use Flute\Core\ServerQuery\QueryDriverInterface;
use Flute\Core\ServerQuery\QueryFailure;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\ServerQuery\Support\GameText;
use Flute\Core\ServerQuery\Transport\HostLookup;
use Flute\Core\ServerQuery\Transport\HttpJson;

/**
 * Palworld REST API (`RESTAPIEnabled=True`, port 8212): basic auth `admin` + the server's AdminPassword
 * (`query_token`).
 */
class PalworldQueryDriver implements QueryDriverInterface
{
    public function query(string $ip, int $port, int $timeout = 3, array $settings = []): QueryResult
    {
        $password = (string) ( $settings[GameCatalog::TOKEN_SETTING] ?? '' );
        if ($password === '') {
            throw new QueryFailure(QueryResult::ERROR_NEEDS_SETTING);
        }

        $base = 'http://' . HostLookup::bracket($ip) . ':' . (int) ( $settings['query_port'] ?? $port ) . '/v1/api/';
        $auth = ['Authorization' => 'Basic ' . base64_encode('admin:' . $password)];

        $info = HttpJson::request($base . 'info', $timeout, $auth);
        $metrics = HttpJson::request($base . 'metrics', $timeout, $auth);

        try {
            $players = HttpJson::request($base . 'players', $timeout, $auth);
        } catch (QueryFailure) {
            $players = [];
        }

        return self::parse($info, $metrics, $players);
    }

    /**
     * @param array<array-key, mixed> $info
     * @param array<array-key, mixed> $metrics
     * @param array<array-key, mixed> $players
     */
    public static function parse(array $info, array $metrics, array $players = []): QueryResult
    {
        if (!isset($info['servername']) && !isset($metrics['currentplayernum'])) {
            throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
        }

        $result = new QueryResult();
        $result->online = true;
        $result->hostname = GameText::strip((string) ( $info['servername'] ?? '' ));
        $result->version = isset($info['version']) ? (string) $info['version'] : null;
        $result->players = (int) ( $metrics['currentplayernum'] ?? 0 );
        $result->maxPlayers = (int) ( $metrics['maxplayernum'] ?? 0 );

        // Only names leave this method: the list also carries player IPs and account ids.
        foreach (is_array($players['players'] ?? null) ? $players['players'] : [] as $player) {
            $name = is_array($player) ? (string) ( $player['name'] ?? '' ) : '';
            if ($name !== '') {
                $result->playersData[] = [
                    'name' => GameText::strip($name),
                    'score' => (int) ( $player['level'] ?? 0 ),
                    'time' => 0.0,
                ];
            }
        }

        $result->additional = [
            'description' => $info['description'] ?? null,
            'uptime' => $metrics['uptime'] ?? null,
            'days' => $metrics['days'] ?? null,
            'fps' => $metrics['serverfps'] ?? null,
        ];

        return $result;
    }
}
