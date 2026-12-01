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
 * GameSpy 2 (Halo, Battlefield Vietnam, America's Army…): one request per section, the three request
 * bytes picking server info, players or teams.
 */
class GameSpy2QueryDriver implements QueryDriverInterface
{
    private const PING_ID = "\x00\x00\x00\x01";

    private const INFO = "\xFF\x00\x00";

    private const PLAYERS = "\x00\xFF\x00";

    public function query(string $ip, int $port, int $timeout = 3, array $settings = []): QueryResult
    {
        $socket = UdpSocket::open($ip, (int) ( $settings['query_port'] ?? $port ), $timeout);
        $accept = static fn(string $p): bool => str_starts_with($p, "\x00" . self::PING_ID);

        $info = $socket->request("\xFE\xFD\x00" . self::PING_ID . self::INFO, $accept);

        try {
            $players = substr($socket->request("\xFE\xFD\x00" . self::PING_ID . self::PLAYERS, $accept), 5);
        } catch (QueryFailure) {
            $players = '';
        }

        return self::parse(substr($info, 5), $players);
    }

    public static function parse(string $info, string $players = ''): QueryResult
    {
        $reader = new ByteReader($info);
        $vars = [];
        while (!$reader->done() && ( $key = $reader->cstring() ) !== '') {
            $vars[$key] = $reader->cstring();
        }

        if ($vars === []) {
            throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
        }

        $result = new QueryResult();
        $result->online = true;
        $result->hostname = GameText::strip($vars['hostname'] ?? '');
        $result->map = GameText::strip($vars['mapname'] ?? '');
        $result->mode = $vars['gametype'] ?? null;
        $result->version = $vars['gamever'] ?? null;
        $result->game = $vars['gamename'] ?? null;
        $result->maxPlayers = (int) ( $vars['maxplayers'] ?? 0 );
        $result->password = isset($vars['password'])
            ? in_array(strtolower($vars['password']), ['1', 'true'], true)
            : null;

        foreach (self::rows($players) as $row) {
            $result->playersData[] = [
                'name' => GameText::strip($row['player'] ?? $row['name'] ?? ''),
                'score' => (int) ( $row['score'] ?? $row['frags'] ?? 0 ),
                'time' => 0.0,
            ];
        }

        $result->players = isset($vars['numplayers']) ? (int) $vars['numplayers'] : count($result->playersData);
        $result->additional = $vars;

        return $result;
    }

    /**
     * Section body: a row count (some games omit it), column names up to an empty one, then values row by row.
     *
     * @return list<array<string, string>>
     */
    private static function rows(string $data): array
    {
        if ($data === '') {
            return [];
        }

        $reader = new ByteReader($data);
        $reader->uint8();
        // Counts stay below 64 and column names start with letters, so a large byte is already a name.
        if ($reader->uint8() > 64) {
            $reader->skip(-1);
        }

        $columns = [];
        while (!$reader->done() && ( $column = $reader->cstring() ) !== '') {
            $columns[] = rtrim($column, '_');
        }

        $rows = [];
        while ($columns !== [] && !$reader->done()) {
            $row = [];
            foreach ($columns as $index => $column) {
                $value = $reader->cstring();
                if ($index === 0 && $value === '') {
                    return $rows;
                }
                $row[$column] = $value;
            }
            $rows[] = $row;
        }

        return $rows;
    }
}
