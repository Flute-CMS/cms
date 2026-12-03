<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Drivers;

use Flute\Core\ServerQuery\QueryDriverInterface;
use Flute\Core\ServerQuery\QueryFailure;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\ServerQuery\Transport\HttpJson;

/**
 * SCP:SL has no public query protocol: live status comes from the central API, matched by game port.
 *
 * Required per-server settings:
 *   - scpsl_account_id : numeric account id (`!id` in server console)
 *   - scpsl_api_key    : API token (`!api` / `!api reset` in server console)
 *
 * @link https://api.scpslgame.com/
 */
class ScpslQueryDriver implements QueryDriverInterface
{
    private const API_URL = 'https://api.scpslgame.com/serverinfo.php';

    public function query(string $ip, int $port, int $timeout = 3, array $settings = []): QueryResult
    {
        $result = new QueryResult();
        $result->game = 'scpsl';

        $accountId = trim((string) ( $settings['scpsl_account_id'] ?? '' ));
        $apiKey = trim((string) ( $settings['scpsl_api_key'] ?? '' ));

        if ($accountId === '' || $apiKey === '') {
            throw new QueryFailure(QueryResult::ERROR_NEEDS_SETTING);
        }

        $url =
            self::API_URL
            . '?'
            . http_build_query([
                'id' => $accountId,
                'key' => $apiKey,
                'players' => 'true',
                'list' => 'true',
                'info' => 'true',
                'version' => 'true',
                'nicknames' => 'true',
            ]);

        $data = HttpJson::request($url, $timeout);

        if (empty($data['Success']) || empty($data['Servers']) || !is_array($data['Servers'])) {
            throw new QueryFailure(QueryResult::ERROR_NEEDS_SETTING, (string) ( $data['Error'] ?? '' ));
        }

        $server = $this->matchServer($data['Servers'], $port);

        if ($server === null) {
            throw new QueryFailure(QueryResult::ERROR_NEEDS_SETTING, "no server on port {$port} under this account");
        }

        // Players is only sent with players=true; Online is always sent, so fall back to it.
        $counter = $server['Players'] ?? $server['Online'] ?? null;
        [$current, $max] = $this->parsePlayers($counter);

        // No boolean online flag: a server reporting a player counter counts as online.
        $result->online = $counter !== null;
        $result->players = $current;
        $result->maxPlayers = $max;

        if (!empty($server['Info'])) {
            $decoded = base64_decode((string) $server['Info'], true);
            $result->hostname = $decoded !== false && $decoded !== '' ? $decoded : (string) $server['Info'];
        }

        if (!empty($server['Version'])) {
            $result->version = (string) $server['Version'];
        }

        $result->playersData = $this->parsePlayersList($server['PlayersList'] ?? null);

        $result->additional = array_filter(
            [
                'account_id' => $accountId,
                'friendly_fire' => $server['FF'] ?? null,
                'whitelist' => $server['WL'] ?? null,
                'modded' => $server['Modded'] ?? null,
                'mods' => $server['Mods'] ?? null,
            ],
            static fn($value) => $value !== null,
        );

        return $result;
    }

    /**
     * @param array<int, mixed> $servers
     * @return array<string, mixed>|null
     */
    private function matchServer(array $servers, int $port): ?array
    {
        foreach ($servers as $server) {
            if (is_array($server) && (int) ( $server['Port'] ?? 0 ) === $port) {
                return $server;
            }
        }

        if (count($servers) === 1 && isset($servers[0]) && is_array($servers[0])) {
            return $servers[0];
        }

        return null;
    }

    /**
     * @return array{0:int,1:int} [current, max]
     */
    private function parsePlayers(mixed $players): array
    {
        if (!is_string($players) || !str_contains($players, '/')) {
            return [0, 0];
        }

        [$current, $max] = explode('/', $players, 2);

        return [max(0, (int) trim($current)), max(0, (int) trim($max))];
    }

    /**
     * @param mixed $list
     * @return array<int, array{name:string, score:int, time:float}>
     */
    private function parsePlayersList(mixed $list): array
    {
        if (!is_array($list)) {
            return [];
        }

        $players = [];

        foreach ($list as $entry) {
            $name = null;

            if (is_string($entry)) {
                $name = $entry;
            } elseif (is_array($entry)) {
                $name = $entry['Nickname'] ?? $entry['ID'] ?? null;
            }

            if (!is_scalar($name) || (string) $name === '') {
                continue;
            }

            $players[] = [
                'name' => (string) $name,
                'score' => 0,
                'time' => 0.0,
            ];
        }

        return $players;
    }
}
