<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Drivers;

use Flute\Core\ServerQuery\QueryDriverInterface;
use Flute\Core\ServerQuery\QueryFailure;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\ServerQuery\Support\ByteReader;
use Flute\Core\ServerQuery\Support\GameText;
use Flute\Core\ServerQuery\Transport\UdpSocket;

/** GameSpy 3/4 (Battlefield 2, 2142, Crysis, Minecraft Query): challenge handshake, then a full status in numbered fragments. */
class GameSpy3QueryDriver implements QueryDriverInterface
{
    private const SESSION = "\x00\x00\x00\x01";

    private const HANDSHAKE = "\xFE\xFD\x09" . self::SESSION;

    private const FULL_STATUS = "\xFF\xFF\xFF\x01";

    public function query(string $ip, int $port, int $timeout = 3, array $settings = []): QueryResult
    {
        $socket = UdpSocket::open($ip, (int) ( $settings['query_port'] ?? $port ), $timeout);

        $reply = $socket->request(self::HANDSHAKE, static fn(string $p): bool => str_starts_with(
            $p,
            "\x09" . self::SESSION,
        ));
        $challenge = (int) rtrim(substr($reply, 5), "\x00");
        // A zero challenge (Battlefield 2) means "send none".
        $token = $challenge === 0 ? '' : pack('N', $challenge & 0xFFFFFFFF);

        $packets = $socket->collect(
            "\xFE\xFD\x00" . self::SESSION . $token . self::FULL_STATUS,
            static fn(array $packets): bool => self::fragments($packets) !== null,
        );

        return self::parse(
            self::fragments($packets) ?? throw new QueryFailure(QueryResult::ERROR_NO_ANSWER, 'fragments missing'),
        );
    }

    /**
     * Fragment bodies in order, or null while one is missing. Each starts `00 session "splitnum\0" id ?`,
     * the last one has the 0x80 bit in its id.
     *
     * @param list<string> $packets
     * @return ?list<string>
     */
    public static function fragments(array $packets): ?array
    {
        $parts = [];
        $count = null;

        foreach ($packets as $packet) {
            if (strlen($packet) < 16 || !str_starts_with($packet, "\x00" . self::SESSION)) {
                continue;
            }

            $id = ord($packet[14]);
            $parts[$id & 0x7F] = substr($packet, 16);
            if ($id & 0x80) {
                $count = ( $id & 0x7F ) + 1;
            }
        }

        if ($count === null || count($parts) < $count) {
            return null;
        }

        ksort($parts);

        return array_values(array_slice($parts, 0, $count, true));
    }

    /**
     * Fragment 0 opens with key\0value\0 pairs up to an empty key; after that every fragment holds column
     * blocks: a name like `player_` or `team_t`, a start row, then values up to an empty one.
     *
     * @param list<string> $fragments
     */
    public static function parse(array $fragments): QueryResult
    {
        $vars = [];
        $columns = [];

        foreach ($fragments as $i => $fragment) {
            $reader = new ByteReader($fragment);

            if ($i === 0) {
                while (!$reader->done() && ( $key = $reader->cstring() ) !== '') {
                    $vars[$key] = $reader->cstring();
                }
            }

            while (!$reader->done()) {
                if ($reader->uint8() <= 2) {
                    continue;
                }
                $reader->skip(-1);

                $column = $reader->cstring();
                if ($column === '') {
                    continue;
                }

                $row = $reader->uint8();
                while (!$reader->done() && ( $value = $reader->cstring() ) !== '') {
                    $columns[$column][$row++] = $value;
                }
            }
        }

        if ($vars === [] && $columns === []) {
            throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
        }

        $result = new QueryResult();
        $result->online = true;
        $result->hostname = GameText::strip($vars['hostname'] ?? $vars['servername'] ?? '');
        $result->map = isset($vars['mapname']) ? GameText::strip($vars['mapname']) : $vars['map'] ?? null;
        $result->mode = $vars['gametype'] ?? $vars['gamemode'] ?? null;
        $result->version = $vars['gamever'] ?? $vars['version'] ?? null;
        $result->password = isset($vars['password']) ? $vars['password'] === '1' : null;
        $result->maxPlayers = (int) ( $vars['maxplayers'] ?? 0 );
        $result->game = $vars['gamename'] ?? $vars['game_id'] ?? null;

        $names = $columns['player_'] ?? $columns['player'] ?? [];
        $bots = $columns['AIBot_'] ?? [];
        foreach ($names as $row => $name) {
            // numplayers counts people only (a BF2 mod may add dozens of bots): the list matches it, bots go to `bots`.
            if (( $bots[$row] ?? '0' ) === '1') {
                continue;
            }
            $result->playersData[] = [
                'name' => GameText::strip($name),
                'score' => (int) ( $columns['score_'][$row] ?? 0 ),
                'time' => 0.0,
            ];
        }

        $result->bots = $bots === [] ? null : count(array_filter($bots, static fn(string $v): bool => $v === '1'));
        $result->players = isset($vars['numplayers']) ? (int) $vars['numplayers'] : count($result->playersData);
        $result->additional = $vars;

        return $result;
    }
}
