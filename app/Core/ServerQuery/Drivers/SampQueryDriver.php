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
 * SA-MP / open.mp: `SAMP` + server IPv4 + port + opcode; `i` = info, `c` = player names and scores.
 *
 * @link https://www.open.mp/docs/tutorials/QueryMechanism
 */
class SampQueryDriver implements QueryDriverInterface
{
    private const HEADER_LENGTH = 11;

    /** Servers stay silent on the player list above this many players. */
    private const MAX_LISTED = 100;

    public function query(string $ip, int $port, int $timeout = 3, array $settings = []): QueryResult
    {
        $address = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? $ip : gethostbyname($ip);
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            throw new QueryFailure(QueryResult::ERROR_CLOSED, "cannot resolve {$ip}");
        }

        $header =
            'SAMP'
            . implode('', array_map(static fn(string $o): string => chr((int) $o), explode('.', $address)))
            . pack('v', $port);
        $socket = UdpSocket::open($address, $port, $timeout);
        $reply = static fn(string $opcode): \Closure => static fn(string $p): bool => str_starts_with(
            $p,
            $header . $opcode,
        );

        $result = self::parseInfo($socket->request($header . 'i', $reply('i')));

        if ($result->players < 1 || $result->players > self::MAX_LISTED) {
            return $result;
        }

        try {
            // `c`, not `d`: many open.mp servers leave `d` unanswered, and the ping it adds is not shown.
            $result->playersData = self::parsePlayers($socket->request($header . 'c', $reply('c'), 1));
        } catch (QueryFailure) {
            // The list is extra; the info answer stands.
            return $result;
        }

        return $result;
    }

    public static function parseInfo(string $packet): QueryResult
    {
        if (!str_starts_with($packet, 'SAMP') || strlen($packet) < ( self::HEADER_LENGTH + 5 )) {
            throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
        }

        $reader = new ByteReader(substr($packet, self::HEADER_LENGTH));
        $string = static fn(): string => GameText::strip($reader->bytes($reader->uint32le()));

        $result = new QueryResult();
        $result->online = true;
        $result->game = 'samp';
        $result->password = $reader->uint8() === 1;
        $result->players = $reader->uint16le();
        $result->maxPlayers = $reader->uint16le();
        $result->hostname = $string();
        $result->mode = $string();
        $result->additional['language'] = $string();

        return $result;
    }

    /** @return list<array{name: string, score: int, time: float}> */
    public static function parsePlayers(string $packet): array
    {
        $reader = new ByteReader(substr($packet, self::HEADER_LENGTH));
        $count = $reader->uint16le();
        $players = [];

        for ($i = 0; $i < $count && !$reader->done(); $i++) {
            $name = GameText::strip($reader->bytes($reader->uint8()));
            $players[] = ['name' => $name, 'score' => $reader->int32le(), 'time' => 0.0];
        }

        return $players;
    }
}
