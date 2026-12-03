<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Drivers;

use Flute\Core\ServerQuery\QueryDriverInterface;
use Flute\Core\ServerQuery\QueryFailure;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\ServerQuery\Support\GameText;
use Flute\Core\ServerQuery\Transport\UdpSocket;

/**
 * Teeworlds 0.6 / DDNet connless server info: `gie3` + token byte, answered by `inf3` and C strings
 * (token, version, name, map, gametype, flags, players, max players, clients, max clients, then five per client).
 */
class TeeworldsQueryDriver implements QueryDriverInterface
{
    /** 6-byte connless header, then the 4-byte connless marker. */
    private const HEADER = "\xFF\xFF\xFF\xFF\xFF\xFF\xFF\xFF\xFF\xFF";

    private const FLAG_PASSWORD = 1;

    public function query(string $ip, int $port, int $timeout = 3, array $settings = []): QueryResult
    {
        $token = random_int(1, 255);
        $packet = UdpSocket::open($ip, (int) ( $settings['query_port'] ?? $port ), $timeout)->request(
            self::HEADER . 'gie3' . chr($token),
            static fn(string $p): bool => substr($p, 10, 4) === 'inf3',
        );

        return self::parse($packet, $token);
    }

    public static function parse(string $packet, ?int $token = null): QueryResult
    {
        if (substr($packet, 10, 4) !== 'inf3') {
            throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
        }

        $fields = explode("\x00", substr($packet, 14));
        if (count($fields) < 10 || $token !== null && (int) $fields[0] !== $token) {
            throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
        }

        $result = new QueryResult();
        $result->online = true;
        $result->version = $fields[1];
        $result->hostname = GameText::strip($fields[2]);
        $result->map = $fields[3];
        $result->mode = $fields[4];
        $result->password = ( (int) $fields[5] & self::FLAG_PASSWORD ) !== 0;
        $result->players = (int) $fields[8];
        $result->maxPlayers = (int) $fields[9];
        $result->additional = ['playing' => (int) $fields[6], 'max_playing' => (int) $fields[7]];

        // 0.6 caps clients at 16; DDNet servers with more append the real "[online/max]" to the name.
        if (preg_match('~^(.*?)\s*\[(\d+)/(\d+)\]$~u', $result->hostname, $m) && (int) $m[3] > $result->maxPlayers) {
            $result->hostname = $m[1];
            $result->players = (int) $m[2];
            $result->maxPlayers = (int) $m[3];
        }

        for ($i = 10; ( $i + 4 ) < count($fields); $i += 5) {
            $result->playersData[] = [
                'name' => GameText::strip($fields[$i]),
                'score' => (int) $fields[$i + 3],
                'time' => 0.0,
            ];
        }

        return $result;
    }
}
