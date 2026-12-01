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
 * Terraria through the TShock REST API (`RestApiEnabled`, port 7878 by default): `/v2/server/status`.
 * A REST token (`query_token`) is sent when set; servers that guard the endpoint answer 401/403 without one.
 */
class TerrariaQueryDriver implements QueryDriverInterface
{
    public function query(string $ip, int $port, int $timeout = 3, array $settings = []): QueryResult
    {
        $params = ['players' => 'true', 'rules' => 'false'];
        $token = trim((string) ( $settings[GameCatalog::TOKEN_SETTING] ?? '' ));
        if ($token !== '') {
            $params['token'] = $token;
        }

        $url =
            'http://'
            . HostLookup::bracket($ip)
            . ':'
            . (int) ( $settings['query_port'] ?? $port )
            . '/v2/server/status?'
            . http_build_query($params);

        return self::parse(HttpJson::request($url, $timeout));
    }

    /** @param array<array-key, mixed> $data */
    public static function parse(array $data): QueryResult
    {
        if ((string) ( $data['status'] ?? '' ) !== '200') {
            throw new QueryFailure(
                in_array((string) ( $data['status'] ?? '' ), ['401', '403'], true)
                    ? QueryResult::ERROR_NEEDS_SETTING
                    : QueryResult::ERROR_WRONG_PROTOCOL,
                (string) ( $data['error'] ?? '' ),
            );
        }

        $result = new QueryResult();
        $result->online = true;
        $result->hostname = GameText::strip((string) ( $data['name'] ?? '' ));
        $result->map = isset($data['world']) ? (string) $data['world'] : null;
        $result->version = isset($data['serverversion']) ? (string) $data['serverversion'] : null;
        $result->players = (int) ( $data['playercount'] ?? 0 );
        $result->maxPlayers = (int) ( $data['maxplayers'] ?? 0 );
        $result->password = isset($data['serverpassword']) ? (bool) $data['serverpassword'] : null;

        foreach (is_array($data['players'] ?? null) ? $data['players'] : [] as $player) {
            $name = is_array($player) ? (string) ( $player['nickname'] ?? '' ) : '';
            if ($name !== '') {
                $result->playersData[] = ['name' => GameText::strip($name), 'score' => 0, 'time' => 0.0];
            }
        }

        $result->additional = array_intersect_key($data, array_flip(['tshockversion', 'uptime', 'port', 'world']));

        return $result;
    }
}
