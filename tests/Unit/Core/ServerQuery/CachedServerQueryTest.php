<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ServerQuery;

use Flute\Core\Cache\Adapters\ArrayAdapterCacheDriver;
use Flute\Core\Cache\SWRQueue;
use Flute\Core\Database\Entities\Server;
use Flute\Core\ServerQuery\CachedServerQuery;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\ServerQuery\ServerQueryService;
use Flute\Tests\Support\FluteTestCase;
use Psr\Log\NullLogger;

/** A display read never waits on a server that already answered once: stale → served, refreshed after the response. */
final class CachedServerQueryTest extends FluteTestCase
{
    private Server $server;

    private ArrayAdapterCacheDriver $cache;

    private CachedServerQuery $query;

    protected function setUp(): void
    {
        parent::setUp();

        RecordingServerQueryDriver::reset();
        SWRQueue::flush();

        $service = new ServerQueryService();
        $service->registerDriver('custom', RecordingServerQueryDriver::class);
        $this->cache = new ArrayAdapterCacheDriver([], new NullLogger());
        $this->query = new CachedServerQuery($service, $this->cache);

        $this->server = new Server();
        $this->server->id = 987_654;
        $this->server->mod = 'custom';
        $this->server->ip = '127.0.0.1';
        $this->server->port = 27015;
    }

    protected function tearDown(): void
    {
        SWRQueue::flush();
        \Flute\Core\Resilience\Locks::via(null);

        parent::tearDown();
    }

    public function test_cold_queries_inline_fresh_reuses_stale_serves_and_queues_refresh(): void
    {
        $cold = $this->query->batch([$this->server]);
        self::assertTrue($cold[$this->server->id]->online);
        self::assertSame(1, RecordingServerQueryDriver::$queryCalls);

        $this->query->batch([$this->server]);
        self::assertSame(1, RecordingServerQueryDriver::$queryCalls, 'a fresh result is reused');
        self::assertFalse(SWRQueue::hasTasks());

        $key = 'server_query.v1.' . $this->server->id . '.' . md5('127.0.0.1:' . $this->server->port . ':custom');
        $old = new QueryResult();
        $this->cache->set($key, ['at' => time() - 60, 'r' => $old], 3600);

        $stale = $this->query->batch([$this->server]);
        self::assertFalse($stale[$this->server->id]->online, 'the stale answer is served as-is');
        self::assertSame(1, RecordingServerQueryDriver::$queryCalls, 'no inline query for a stale result');
        self::assertTrue(SWRQueue::hasTasks(), 'the refresh runs after the response');
    }

    public function test_a_cold_server_another_request_is_asking_is_not_asked_again(): void
    {
        \Flute\Core\Resilience\Locks::via(false);
        $key = 'server_query.v1.' . $this->server->id . '.' . md5('127.0.0.1:' . $this->server->port . ':custom');
        $asking = \Flute\Core\Resilience\Locks::acquire($key . '.asking', 3);
        self::assertNotNull($asking);

        try {
            $result = $this->query->batch([$this->server]);

            self::assertArrayNotHasKey($this->server->id, $result, 'no answer yet is not a down server');
            self::assertSame(
                0,
                RecordingServerQueryDriver::$queryCalls,
                'the page does not wait on the same server twice',
            );
        } finally {
            $asking->release();
        }

        self::assertArrayHasKey($this->server->id, $this->query->batch([$this->server]), 'asked once it is free');
    }

    public function test_a_public_snapshot_uses_background_results_without_touching_the_network(): void
    {
        self::assertSame([], $this->query->snapshot([$this->server]));
        self::assertSame(0, RecordingServerQueryDriver::$queryCalls);
        self::assertFalse(SWRQueue::hasTasks());

        $this->query->refreshPending([$this->server]);
        self::assertTrue($this->query->snapshot([$this->server])[$this->server->id]->online);
        $this->query->refreshPending([$this->server]);

        self::assertSame(1, RecordingServerQueryDriver::$queryCalls);
        self::assertFalse(SWRQueue::hasTasks());
    }

    public function test_each_cold_server_is_claimed_right_before_it_is_asked_and_read_again_once_claimed(): void
    {
        \Flute\Core\Resilience\Locks::via(false);
        $second = new Server();
        $second->id = 987_655;
        $second->mod = 'custom';
        $second->ip = '127.0.0.1';
        $second->port = 27016;
        $secondKey = 'server_query.v1.' . $second->id . '.' . md5('127.0.0.1:27016:custom');
        $stored = new QueryResult();
        $stored->hostname = 'stored by another request';
        $freeWhileFirstAsked = null;

        RecordingServerQueryDriver::$during = function (int $port) use (
            $secondKey,
            $stored,
            &$freeWhileFirstAsked,
        ): void {
            if ($port !== 27015) {
                return;
            }
            $other = \Flute\Core\Resilience\Locks::acquire($secondKey . '.asking', 3);
            $freeWhileFirstAsked = $other !== null;
            $other?->release();
            $this->cache->set($secondKey, ['at' => time(), 'r' => $stored], 3600);
        };

        $result = $this->query->batch([$this->server, $second]);

        self::assertTrue($freeWhileFirstAsked, 'the second server is not held while the first is asked');
        self::assertSame('stored by another request', $result[$second->id]->hostname);
        self::assertSame(1, RecordingServerQueryDriver::$queryCalls, 'an answer stored meanwhile is not asked again');
    }

    public function test_a_cold_server_is_asked_when_the_lock_store_fails(): void
    {
        $down = $this->createStub(\Predis\ClientInterface::class);
        $down->method('__call')->willThrowException(new \RuntimeException('connection refused'));
        \Flute\Core\Resilience\Locks::via($down);

        $result = $this->query->batch([$this->server]);

        self::assertTrue($result[$this->server->id]->online);
        self::assertSame(1, RecordingServerQueryDriver::$queryCalls);
    }

    public function test_refresh_queries_live_and_replaces_the_served_answer(): void
    {
        $key = 'server_query.v1.' . $this->server->id . '.' . md5('127.0.0.1:' . $this->server->port . ':custom');
        $this->cache->set($key, ['at' => time() - 60, 'r' => new QueryResult()], 3600);

        $live = $this->query->refresh([$this->server]);

        self::assertTrue($live[$this->server->id]->online);
        self::assertSame(1, RecordingServerQueryDriver::$queryCalls);
        self::assertFalse(SWRQueue::hasTasks(), 'nothing is left for after a response');
        self::assertTrue(
            $this->query->batch([$this->server])[$this->server->id]->online,
            'batch serves the new answer',
        );
        self::assertSame(1, RecordingServerQueryDriver::$queryCalls, 'and it is fresh');
        self::assertSame([], $this->query->refresh([]));
    }
}
