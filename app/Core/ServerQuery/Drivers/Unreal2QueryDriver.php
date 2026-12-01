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
 * Unreal Engine 2 (UT2004, Killing Floor): query port = game port + 1, request `79 00 00 00 <type>`,
 * type 0 = server info, 2 = players (may span several datagrams).
 */
class Unreal2QueryDriver implements QueryDriverInterface
{
    private const INFO = 0;

    private const PLAYERS = 2;

    public function query(string $ip, int $port, int $timeout = 3, array $settings = []): QueryResult
    {
        $socket = UdpSocket::open($ip, (int) ( $settings['query_port'] ?? $port ), $timeout);
        $info = $socket->request(
            self::request(self::INFO),
            static fn(string $p): bool => self::type($p) === self::INFO,
        );

        try {
            // No end marker: the list is whole once the server goes quiet.
            $players = $socket->collect(self::request(self::PLAYERS), static fn(): bool => false, 16, 0.3);
        } catch (QueryFailure) {
            $players = [];
        }

        return self::parse(
            $info,
            array_values(array_filter($players, static fn(string $p): bool => self::type($p) === self::PLAYERS)),
        );
    }

    /** @param list<string> $playerPackets */
    public static function parse(string $info, array $playerPackets = []): QueryResult
    {
        if (self::type($info) !== self::INFO) {
            throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
        }

        $reader = new ByteReader(substr($info, 5));
        $reader->uint32le();
        self::string($reader);

        $result = new QueryResult();
        $result->online = true;
        $result->additional['game_port'] = $reader->uint32le();
        $result->additional['query_port'] = $reader->uint32le();
        $result->hostname = self::string($reader);
        $result->map = self::string($reader);
        $result->mode = self::string($reader);
        $result->players = $reader->uint32le();
        $result->maxPlayers = $reader->uint32le();
        $bots = 0;

        foreach ($playerPackets as $packet) {
            $reader = new ByteReader(substr($packet, 5));
            while ($reader->remaining() >= 4) {
                $id = $reader->uint32le();
                $name = self::string($reader);
                $ping = $reader->uint32le();
                $score = $reader->int32le();
                $reader->uint32le();

                // Id 0 rows are team scores; ping 0 rows are bots.
                if ($id === 0) {
                    continue;
                }
                if ($ping === 0) {
                    $bots++;
                }
                $result->playersData[] = ['name' => $name, 'score' => $score, 'time' => 0.0];
            }
        }

        $result->bots = $playerPackets === [] ? null : $bots;

        return $result;
    }

    /**
     * Length byte; with the top bit set the string is UCS-2 of (length & 0x7F) characters, else a C string. Color codes
     * (`ESC R G B`) are dropped.
     */
    private static function string(ByteReader $reader): string
    {
        $length = $reader->uint8();

        if ($length >= 0x80) {
            $text = (string) mb_convert_encoding($reader->bytes(( $length & 0x7F ) * 2), 'UTF-8', 'UCS-2LE');
        } else {
            // The length byte undercounts colored names: the string runs to its terminator.
            $text = GameText::utf8((string) preg_replace('/\x1b.../s', '', $length === 0 ? '' : $reader->cstring()));
        }

        return GameText::strip(rtrim($text, "\x00"));
    }

    private static function request(int $type): string
    {
        return "\x79\x00\x00\x00" . chr($type);
    }

    private static function type(string $packet): ?int
    {
        return strlen($packet) >= 5 ? ord($packet[4]) : null;
    }
}
