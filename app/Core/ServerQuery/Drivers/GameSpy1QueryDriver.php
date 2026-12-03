<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Drivers;

use Flute\Core\ServerQuery\QueryDriverInterface;
use Flute\Core\ServerQuery\QueryFailure;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\ServerQuery\Support\GameText;
use Flute\Core\ServerQuery\Transport\UdpSocket;

/**
 * GameSpy 1 (Unreal Tournament, Battlefield 1942…): `\status\` answered by `\key\value` text over
 * several datagrams, each tagged `\queryid\<id>.<part>`, the last one carrying `\final\`.
 */
class GameSpy1QueryDriver implements QueryDriverInterface
{
    public function query(string $ip, int $port, int $timeout = 3, array $settings = []): QueryResult
    {
        $packets = UdpSocket::open($ip, (int) ( $settings['query_port'] ?? $port ), $timeout)->collect(
            '\\status\\',
            static fn(array $packets): bool => self::merge($packets) !== null,
        );

        return self::parse(
            self::merge($packets) ?? throw new QueryFailure(QueryResult::ERROR_NO_ANSWER, 'parts missing'),
        );
    }

    /**
     * Key/values of all parts once the final one and every part before it arrived; null until then.
     *
     * @param list<string> $packets
     * @return ?array<string, string>
     */
    public static function merge(array $packets): ?array
    {
        $parts = [];
        $last = null;

        foreach ($packets as $index => $packet) {
            $pairs = self::pairs($packet);
            $number = isset($pairs['queryid']) && str_contains($pairs['queryid'], '.')
                ? (int) explode('.', $pairs['queryid'])[1]
                : $index + 1;

            if (array_key_exists('final', $pairs)) {
                $last = $number;
            }

            unset($pairs['final'], $pairs['queryid']);
            $parts[$number] = $pairs;
        }

        if ($last === null || count($parts) < $last) {
            return null;
        }

        ksort($parts);

        return array_merge(...array_values($parts));
    }

    /** @param array<string, string> $vars */
    public static function parse(array $vars): QueryResult
    {
        if (!isset($vars['hostname']) && !isset($vars['numplayers'])) {
            throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
        }

        $lower = array_change_key_case($vars);
        $result = new QueryResult();
        $result->online = true;
        $result->hostname = GameText::strip($lower['hostname'] ?? '');
        $result->map = GameText::strip($lower['mapname'] ?? $lower['maptitle'] ?? '');
        $result->mode = $lower['gametype'] ?? null;
        $result->version = $lower['gamever'] ?? null;
        $result->game = $lower['gamename'] ?? null;
        $result->maxPlayers = (int) ( $lower['maxplayers'] ?? 0 );
        $result->password = isset($lower['password'])
            ? in_array(strtolower($lower['password']), ['1', 'true'], true)
            : null;

        foreach ($lower as $key => $value) {
            if (preg_match('/^(?:player|playername)_(\d+)$/', (string) $key, $m)) {
                $result->playersData[] = [
                    'name' => GameText::strip($value),
                    'score' => (int) ( $lower['frags_' . $m[1]] ?? $lower['score_' . $m[1]] ?? 0 ),
                    'time' => 0.0,
                ];
            }
        }

        // Battlefield 1942 leaves departed players in the list.
        $numPlayers = isset($lower['numplayers']) ? (int) $lower['numplayers'] : count($result->playersData);
        $result->playersData = array_slice($result->playersData, 0, $numPlayers);
        $result->players = $numPlayers;
        $result->additional = array_filter(
            $vars,
            static fn(int|string $key): bool => !preg_match('/_\d+$/', (string) $key),
            ARRAY_FILTER_USE_KEY,
        );

        return $result;
    }

    /** @return array<string, string> */
    private static function pairs(string $packet): array
    {
        $tokens = explode('\\', GameText::utf8($packet));
        array_shift($tokens);
        $pairs = [];

        for ($i = 0; $i < count($tokens); $i += 2) {
            if ($tokens[$i] !== '') {
                $pairs[$tokens[$i]] = $tokens[$i + 1] ?? '';
            }
        }

        return $pairs;
    }
}
