<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Drivers;

use Flute\Core\ServerQuery\QueryDriverInterface;
use Flute\Core\ServerQuery\QueryFailure;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\ServerQuery\Support\ByteReader;
use Flute\Core\ServerQuery\Support\GameText;
use Flute\Core\ServerQuery\Transport\UdpSocket;

/**
 * All-Seeing Eye (Multi Theft Auto: the query port is the game port + 123): `s` answered with `EYE1` and
 * strings whose length byte counts itself.
 */
class AseQueryDriver implements QueryDriverInterface
{
    public function query(string $ip, int $port, int $timeout = 3, array $settings = []): QueryResult
    {
        $packet = UdpSocket::open(
            $ip,
            (int) ( $settings['query_port'] ?? $port ),
            $timeout,
        )->request('s', static fn(string $p): bool => str_starts_with($p, 'EYE1'));

        return self::parse($packet);
    }

    public static function parse(string $packet): QueryResult
    {
        if (!str_starts_with($packet, 'EYE1')) {
            throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
        }

        $reader = new ByteReader(substr($packet, 4));
        $string = static fn(): string => $reader->bytes($reader->uint8() - 1);

        $result = new QueryResult();
        $result->online = true;
        $result->game = $string();
        $gamePort = (int) $string();
        $result->hostname = GameText::strip($string());
        $result->mode = GameText::strip($string());
        $result->map = GameText::strip($string());
        $result->version = $string();
        $result->password = $string() === '1';
        $result->players = (int) $string();
        $result->maxPlayers = (int) $string();

        $rules = [];
        while (!$reader->done() && ( $key = $string() ) !== '') {
            $rules[$key] = $string();
        }

        while (!$reader->done()) {
            $flags = $reader->uint8();
            $player = ['name' => '', 'score' => 0, 'time' => 0.0];

            if ($flags & 1) {
                $player['name'] = GameText::strip($string());
            }
            if ($flags & 2) {
                $string();
            }
            if ($flags & 4) {
                $string();
            }
            if ($flags & 8) {
                $player['score'] = (int) $string();
            }
            if ($flags & 16) {
                $string();
            }
            if ($flags & 32) {
                $player['time'] = (float) $string();
            }

            if ($player['name'] !== '') {
                $result->playersData[] = $player;
            }
        }

        $result->additional = ['game_port' => $gamePort, 'rules' => $rules];

        return $result;
    }
}
