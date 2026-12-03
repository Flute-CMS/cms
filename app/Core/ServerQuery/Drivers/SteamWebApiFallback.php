<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Drivers;

use Flute\Core\Integrations\ExternalApi;
use Flute\Core\ServerQuery\QueryResult;
use Throwable;

/**
 * HTTP fallback for Valve servers when UDP is blocked: the Steam master server
 * list, read through the shared transport so it spends the site's one key budget.
 */
class SteamWebApiFallback
{
    private const PATH = 'IGameServersService/GetServerList/v1/';

    /** Live status: remembered briefly and never served once outdated. */
    private const TTL = 60;

    /**
     * Steam answers an address filter only next to the game's app id: alone it lists nothing.
     *
     * @return ?QueryResult null = no app id, Steam does not list the server, has no key or cannot be asked right now
     */
    public static function query(string $ip, int $port, ?string $appId, ?ExternalApi $api = null): ?QueryResult
    {
        if ($appId === null || !ctype_digit($appId)) {
            return null;
        }

        $result = ( $api ?? app(ExternalApi::class) )->get(
            'steam',
            self::PATH,
            ['filter' => "\\appid\\{$appId}\\addr\\{$ip}:{$port}", 'limit' => 1],
            self::TTL,
            negativeTtl: self::TTL,
            staleTtl: 0,
        );

        return $result->ok() ? self::parseApiResponse($result->data) : null;
    }

    /**
     * ponytail: one server after another; the breaker stops a dead Steam after a few. Parallel when the transport can.
     *
     * @param array<array-key, array{ip: string, port: int, app?: ?string}> $servers keyed by ID
     * @param ?float $until no call starts after it; the last one started may run its own timeout past it
     * @return array<array-key, QueryResult> keyed by ID
     */
    public static function queryBatch(array $servers, ?ExternalApi $api = null, ?float $until = null): array
    {
        $results = [];

        foreach ($servers as $id => $cfg) {
            if ($until !== null && microtime(true) >= $until) {
                break;
            }

            try {
                $result = self::query($cfg['ip'], (int) $cfg['port'], $cfg['app'] ?? null, $api);
            } catch (Throwable $e) {
                if (function_exists('logs')) {
                    logs()->warning("Steam server list failed for {$cfg['ip']}:{$cfg['port']}: {$e->getMessage()}");
                }

                continue;
            }

            if ($result !== null) {
                $results[$id] = $result;
            }
        }

        return $results;
    }

    /** @param array<array-key, mixed>|null $data */
    private static function parseApiResponse(?array $data): ?QueryResult
    {
        $response = $data['response'] ?? null;
        $srv = is_array($response) && is_array($response['servers'] ?? null) ? $response['servers'][0] ?? null : null;
        if (!is_array($srv)) {
            return null;
        }

        $result = new QueryResult();
        $result->online = true;
        $result->hostname = self::text($srv['name'] ?? null);
        $result->map = self::text($srv['map'] ?? null);
        $result->bots = isset($srv['bots']) ? self::count($srv['bots']) : null;
        $result->players = max(0, self::count($srv['players'] ?? null) - ( $result->bots ?? 0 ));
        $result->maxPlayers = self::count($srv['max_players'] ?? null);
        $appId = self::count($srv['appid'] ?? null);
        $result->game = $appId > 0 ? (string) $appId : null;
        $result->version = self::text($srv['version'] ?? null);
        $result->additional = [
            'description' => self::text($srv['gamedir'] ?? null) ?? '',
            'app_id' => $appId,
            'vac' => filter_var($srv['secure'] ?? false, FILTER_VALIDATE_BOOL) ? 1 : 0,
            'steam_web_api' => true,
        ];

        return $result;
    }

    private static function text(mixed $value): ?string
    {
        return is_scalar($value) && !is_bool($value) ? (string) $value : null;
    }

    private static function count(mixed $value): int
    {
        return max(0, (int) filter_var($value, FILTER_VALIDATE_INT, ['options' => ['default' => 0]]));
    }
}
