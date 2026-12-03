<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Drivers;

use Flute\Core\ServerQuery\QueryDriverInterface;
use Flute\Core\ServerQuery\QueryFailure;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\ServerQuery\Support\GameText;
use Flute\Core\ServerQuery\Transport\UdpSocket;

/**
 * Quake 3 family (Call of Duty 1/2/4, Quake III, Urban Terror, Enemy Territory): `getstatus` answered by
 * `statusResponse`, a `\key\value` line, then one `score ping "name"` line per player.
 */
class Quake3QueryDriver implements QueryDriverInterface
{
    private const OOB = "\xFF\xFF\xFF\xFF";

    public function query(string $ip, int $port, int $timeout = 3, array $settings = []): QueryResult
    {
        $packet = UdpSocket::open($ip, (int) ( $settings['query_port'] ?? $port ), $timeout)->request(self::OOB
        . "getstatus\n", static fn(string $p): bool => str_starts_with($p, self::OOB . 'statusResponse'));

        return self::parse($packet);
    }

    public static function parse(string $packet): QueryResult
    {
        if (!str_starts_with($packet, self::OOB . 'statusResponse')) {
            throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
        }

        $lines = explode("\n", rtrim(substr($packet, 4), "\x00\n"));
        $vars = self::keyValues($lines[1] ?? '');

        $result = new QueryResult();
        $result->online = true;
        $result->hostname = GameText::strip($vars['sv_hostname'] ?? $vars['hostname'] ?? '');
        $result->map = $vars['mapname'] ?? null;
        $result->mode = $vars['g_gametype'] ?? $vars['gametype'] ?? null;
        $result->version = $vars['shortversion'] ?? $vars['version'] ?? null;
        $result->game = $vars['gamename'] ?? null;
        $result->maxPlayers = (int) ( $vars['sv_maxclients'] ?? $vars['maxclients'] ?? 0 );
        $result->password = isset($vars['g_needpass']) || isset($vars['pswrd'])
            ? ( $vars['g_needpass'] ?? $vars['pswrd'] ) === '1'
            : null;
        $result->secure = isset($vars['sv_punkbuster']) ? $vars['sv_punkbuster'] === '1' : null;

        $bots = 0;
        foreach (array_slice($lines, 2) as $line) {
            if (!preg_match('/^(-?\d+)\s+(-?\d+)\s+(?:-?\d+\s+)?"(.*)"/', $line, $m)) {
                continue;
            }

            // Bots report ping 0: humans always have one.
            if ((int) $m[2] === 0) {
                $bots++;
            }

            $result->playersData[] = ['name' => GameText::strip($m[3]), 'score' => (int) $m[1], 'time' => 0.0];
        }

        $result->players = count($result->playersData);
        $result->bots = $bots;
        $result->additional = $vars;

        return $result;
    }

    /**
     * `\key\value\key\value` (Quake info strings, also FiveM's `infoResponse`).
     *
     * @return array<string, string>
     */
    public static function keyValues(string $line): array
    {
        $tokens = explode('\\', ltrim($line, '\\'));
        $vars = [];

        for ($i = 0; ( $i + 1 ) < count($tokens); $i += 2) {
            $vars[$tokens[$i]] = $tokens[$i + 1];
        }

        return $vars;
    }
}
