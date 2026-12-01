<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Services;

use Flute\Core\Database\Entities\PanelConnection;
use Flute\Core\Database\Entities\Server;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\ServerQuery\ServerQueryService;
use Flute\Core\Servers\MapPictures;
use Flute\Core\Servers\ServerPlayerHistory;

/**
 * One cached status per server: provider status first, UDP query only enriches game facts; never fan out over a grid.
 */
final class ServerLiveStatusService
{
    private const CACHE_TTL = 15;

    /** @return array<string, mixed> */
    public function snapshot(Server $server): array
    {
        $cacheKey = 'admin.server.status.' . $server->id;

        return cache()->callback(
            $cacheKey,
            function () use ($server) {
                $payload = ['success' => true, 'online' => false, 'checkedAt' => time()];

                $connection = $this->connection($server);
                $live = $connection !== null
                    ? app(PanelProviderRegistry::class)
                        ->for($connection)
                        ->liveStatus($connection, (string) ( $server->panel_identifier ?? '' ))
                    : null;

                if ($live !== null) {
                    $payload['online'] = (bool) $live['online'];

                    if (isset($live['metrics']) && is_array($live['metrics'])) {
                        $payload['panel'] = array_merge(['state' => $live['state']], $live['metrics']);
                    }

                    if ($payload['online'] && isset($live['facts']) && is_array($live['facts'])) {
                        $facts = $live['facts'];
                        $map = (string) ( $facts['map'] ?? '' );
                        $payload['hostname'] = (string) ( $facts['hostname'] ?? '' );
                        $payload['map'] = $map;
                        $payload['players'] = (int) ( $facts['players'] ?? 0 );
                        $payload['maxPlayers'] = (int) ( $facts['maxPlayers'] ?? 0 );
                        if ($map !== '') {
                            $payload['mapImage'] = self::mapImage($server->mod, $map);
                        }
                    }
                }

                if ($live === null || $payload['online']) {
                    try {
                        $result = app(ServerQueryService::class)->query($server, 2);

                        if ($result->online) {
                            $payload = array_merge($payload, self::gameFacts($server, $result));
                        } elseif ($result->error !== null) {
                            $payload['error'] = $result->error;
                            $payload['errorMessage'] = (string) ( $result->additional['message'] ?? '' );
                        }
                    } catch (\Throwable) {
                        // @mago-expect lint:no-empty-catch-clause — an unreachable server keeps the offline payload.
                    }
                }

                if ($payload['online'] || $live !== null) {
                    ServerPlayerHistory::record($server->id, (int) ( $payload['players'] ?? 0 ));
                }

                return $payload;
            },
            self::CACHE_TTL,
        );
    }

    /**
     * Shared with the list warm-up so both writers agree on the shape.
     *
     * @return array<string, mixed>
     */
    public static function gameFacts(Server $server, QueryResult $result): array
    {
        $map = (string) ( $result->map ?? '' );
        $metrics = (array) ( $result->additional['metrics'] ?? [] );

        return [
            'online' => true,
            'hostname' => (string) ( $result->hostname ?? '' ),
            'map' => $map,
            'version' => (string) ( $result->version ?? '' ),
            'players' => $result->players,
            'maxPlayers' => $result->maxPlayers,
            'mapImage' => self::mapImage($server->mod, $map),
            'uptime' => isset($result->additional['uptime']) ? (int) $result->additional['uptime'] : null,
            'tps' => isset($metrics['tps']) ? round((float) $metrics['tps'], 1) : null,
            'list' => array_slice(
                array_map(static fn(array $p): array => [
                    'name' => (string) ( $p['name'] ?? '' ),
                    'score' => (int) ( $p['score'] ?? 0 ),
                    'time' => (int) ( $p['time'] ?? 0 ),
                ], array_values(array_filter($result->playersData, 'is_array'))),
                0,
                100,
            ),
        ];
    }

    private function connection(Server $server): ?PanelConnection
    {
        $connectionId = (int) ( $server->panel_connection_id ?? 0 );

        if ($connectionId <= 0) {
            return null;
        }

        $connection = PanelConnection::findByPK($connectionId);

        return $connection !== null && $connection->enabled ? $connection : null;
    }

    private static function mapImage(string $mod, string $map): ?string
    {
        return MapPictures::url($mod, $map, placeholder: true);
    }
}
