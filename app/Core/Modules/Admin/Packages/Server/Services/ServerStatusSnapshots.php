<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Services;

use Flute\Core\Database\Entities\Server;
use Flute\Core\ServerQuery\CachedServerQuery;
use Flute\Core\Servers\ServerPlayerHistory;

/**
 * Status snapshots for admin grids, served through the shared cached game query; per-server panel probes never fan
 * out over a grid (they exhausted PHP workers).
 */
final class ServerStatusSnapshots
{
    private const KEY = 'admin.server.status.';

    private const TTL = 30;

    private CachedServerQuery $query;

    public function __construct(?CachedServerQuery $query = null)
    {
        $this->query = $query ?? new CachedServerQuery();
    }

    /**
     * Serves enabled servers without a fresh snapshot and caches the answers; a live batch runs only where no
     * background consumer refreshes the cache. Failures are silent by design.
     *
     * @param iterable<Server> $servers
     */
    public function warm(iterable $servers): void
    {
        $targets = [];
        foreach ($servers as $server) {
            if (!$server->enabled || is_array(cache()->get(self::KEY . $server->id))) {
                continue;
            }

            $targets[] = $server;
        }

        if ($targets === []) {
            return;
        }

        try {
            $results = $this->query->forDisplay($targets);
        } catch (\Throwable) {
            return;
        }

        foreach ($targets as $server) {
            $result = $results[$server->id] ?? null;

            if ($result === null) {
                continue;
            }

            $payload = ['success' => true, 'online' => false, 'checkedAt' => time()];

            if ($result->online) {
                $payload = array_merge($payload, ServerLiveStatusService::gameFacts($server, $result));
                ServerPlayerHistory::record($server->id, $result->players);
            } elseif ($result->error !== null) {
                // The server card reads this same entry: without the reason it falls back to a vaguer line.
                $payload['error'] = $result->error;
                $payload['errorMessage'] = (string) ( $result->additional['message'] ?? '' );
            }

            cache()->set(self::KEY . $server->id, $payload, self::TTL);
        }
    }

    /** @return array<array-key, mixed> empty when the server was never probed */
    public function get(int $serverId): array
    {
        $snapshot = cache()->get(self::KEY . $serverId);

        return is_array($snapshot) ? $snapshot : [];
    }
}
