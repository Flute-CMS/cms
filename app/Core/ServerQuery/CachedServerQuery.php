<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery;

use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\Cache\AbstractCacheDriver;
use Flute\Core\Cache\SWRQueue;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Queue\QueueService;
use Flute\Core\Resilience\LockHandle;
use Flute\Core\Resilience\Locks;
use Throwable;

/**
 * Pages serve a cached result and refresh it after the response: a dead server must not stall a page view.
 */
final class CachedServerQuery
{
    /** Cache tag of every stored answer: tests and server edits purge them all at once. */
    public const TAG = 'server_query';

    private const FRESH = 15;

    private const KEEP = 3600;

    public function __construct(
        private readonly ?ServerQueryService $service = null,
        private readonly ?AbstractCacheDriver $cache = null,
    ) {
    }

    /**
     * @param Server[] $servers
     * @return array<int, QueryResult> keyed by server ID; a cold server another request is asking is missing: unknown, not down
     */
    public function batch(array $servers, int $timeout = 2): array
    {
        [$results, $stale, $cold] = $this->partition($servers);

        if ($stale !== []) {
            $ids = implode(',', array_map(static fn(Server $s): int => (int) $s->id, $stale));
            SWRQueue::queue('server_query.batch.' . $ids, fn() => $this->store($stale, $timeout));
        }

        // Socket servers are asked at once in one batch; HTTP and module drivers are asked on their own, one after another.
        $gathered = array_filter($cold, fn(Server $server): bool => $this->service()->isGathered($server, $timeout));
        if ($gathered !== []) {
            // Lookups block on the system resolver: warm them before the claims, whose lease covers only the query.
            $this->service()->lookUp($gathered);
        }
        $groups = [
            $gathered,
            ...array_map(static fn(Server $server): array => [$server], array_diff_key($cold, $gathered)),
        ];

        foreach ($groups as $group) {
            $results = $this->askCold($group, $timeout) + $results;
        }

        return $results;
    }

    /**
     * @param Server[] $servers
     * @return array<int, QueryResult> an unanswered server is absent
     */
    public function forDisplay(array $servers): array
    {
        if ($servers === []) {
            return [];
        }

        try {
            if (!is_cli() && app(QueueService::class)->hasBackgroundConsumer()) {
                return $this->snapshot($servers, queueRefresh: true);
            }
        } catch (Throwable $e) {
            logs()->warning('server_query.refresh_queue_failed', ['error' => $e->getMessage()]);
        }

        return $this->batch($servers);
    }

    /**
     * @param Server[] $servers
     * @return array<int, QueryResult>
     */
    public function snapshot(array $servers, bool $queueRefresh = false): array
    {
        [$results, $stale, $cold] = $this->partition($servers);
        if ($queueRefresh && ( $cold !== [] || $stale !== [] )) {
            $this->queueRefresh([...$cold, ...$stale]);
        }

        return $results;
    }

    /** @param Server[] $servers */
    public function refreshPending(array $servers): void
    {
        [, $stale, $cold] = $this->partition($servers);
        $this->refresh([...$cold, ...$stale]);
    }

    /** @param Server[] $servers */
    private function queueRefresh(array $servers): void
    {
        $queue = app(QueueService::class);
        $ids = [];
        foreach ($servers as $server) {
            $ids[self::key($server)] = $server->id;
        }
        foreach (array_chunk($ids, 10, preserve_keys: true) as $batch) {
            $queue->pushBackgroundOnce(
                RefreshServerQueries::class,
                'server_query.queue_refresh',
                array_keys($batch),
                static fn(array $keys): array => ['ids' => array_map(
                    static fn(string $key): int => $batch[$key],
                    $keys,
                )],
            );
        }
    }

    /**
     * @param Server[] $servers
     * @return array{array<int, QueryResult>, list<Server>, list<Server>}
     */
    private function partition(array $servers): array
    {
        $results = [];
        $stale = [];
        $cold = [];

        foreach ($servers as $server) {
            $id = (int) $server->id;
            if (( $live = LinkLiveState::queryResult($id) ) !== null) {
                $results[$id] = $live;

                continue;
            }

            $entry = $this->entry($server);
            if ($entry === null) {
                $cold[] = $server;

                continue;
            }

            $results[$id] = $entry['r'];
            if ($entry['at'] < ( time() - self::FRESH )) {
                $stale[] = $server;
            }
        }

        return [$results, $stale, $cold];
    }

    /**
     * Live query for schedulers: a console run has no response after which a refresh could queue.
     *
     * @param Server[] $servers
     * @return array<int, QueryResult> keyed by server ID
     */
    public function refresh(array $servers, int $timeout = 2): array
    {
        return $servers === [] ? [] : $this->store($servers, $timeout);
    }

    /**
     * Claims each server right before it is asked and holds the claim while it is. A server another request is
     * asking is left out: its status is not known yet. A lock store that cannot answer protects nothing, so the
     * server is asked anyway.
     *
     * @param Server[] $servers
     * @return array<int, QueryResult>
     */
    private function askCold(array $servers, int $timeout): array
    {
        $results = [];
        $asked = [];
        $claims = [];
        $lease = ServerQueryService::batchSeconds(max(1, $timeout)) + 1;

        try {
            foreach ($servers as $server) {
                $claim = Locks::claim(self::key($server) . '.asking', $lease);
                if ($claim === false) {
                    continue;
                }
                if ($claim instanceof LockHandle) {
                    $claims[] = $claim;
                }

                // Another request may have stored the answer while this one waited for the claim.
                $entry = $this->entry($server);
                if ($entry !== null) {
                    $results[(int) $server->id] = $entry['r'];
                } else {
                    $asked[] = $server;
                }
            }

            return $asked === [] ? $results : $this->store($asked, $timeout) + $results;
        } finally {
            foreach ($claims as $claim) {
                $claim->release();
            }
        }
    }

    /**
     * @param Server[] $servers
     * @return array<int, QueryResult>
     */
    private function store(array $servers, int $timeout): array
    {
        $results = $this->service()->queryBatch($servers, $timeout);

        foreach ($servers as $server) {
            if (isset($results[$server->id])) {
                $this->cache()->set(
                    self::key($server),
                    ['at' => time(), 'r' => $results[$server->id]],
                    self::KEEP,
                    [self::TAG],
                );
            }
        }

        return $results;
    }

    /** @return array{at: int, r: QueryResult}|null */
    private function entry(Server $server): ?array
    {
        $entry = $this->cache()->get(self::key($server)); // @mago-expect analysis:mixed-assignment — cache is untyped
        $result = is_array($entry) ? $entry['r'] ?? null : null; // @mago-expect analysis:mixed-assignment

        return $result instanceof QueryResult ? ['at' => (int) ( $entry['at'] ?? 0 ), 'r' => $result] : null;
    }

    private function service(): ServerQueryService
    {
        /** @var ServerQueryService */
        return $this->service ?? app(ServerQueryService::class);
    }

    private function cache(): AbstractCacheDriver
    {
        /** @var AbstractCacheDriver */
        return $this->cache ?? cache();
    }

    private static function key(Server $server): string
    {
        // The endpoint is part of the key: an edited address never serves the old answer.
        return 'server_query.v1.' . $server->id . '.' . md5($server->ip . ':' . $server->port . ':' . $server->mod);
    }
}
