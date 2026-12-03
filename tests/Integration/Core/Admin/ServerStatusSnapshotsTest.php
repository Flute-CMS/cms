<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery {
    if (!function_exists(__NAMESPACE__ . '\\is_cli')) {
        // Namespace-local stub: the warm-up's contract is the HTTP worker's, where a queue consumer can spare it.
        function is_cli(): bool
        {
            return false;
        }
    }
}

namespace Flute\Tests\Integration\Core\Admin {
    use DateTimeImmutable;
    use Flute\Admin\Packages\Server\Services\ServerStatusSnapshots;
    use Flute\Core\Cache\SWRQueue;
    use Flute\Core\Database\DatabaseConnection;
    use Flute\Core\Database\Entities\Server;
    use Flute\Core\Queue\QueueService;
    use Flute\Core\ServerQuery\CachedServerQuery;
    use Flute\Core\ServerQuery\RefreshServerQueries;
    use Flute\Core\ServerQuery\ServerQueryService;
    use Flute\Tests\Support\IntegrationTestCase;
    use Flute\Tests\Unit\Core\ServerQuery\RecordingServerQueryDriver;
    use PHPUnit\Framework\Attributes\PreserveGlobalState;
    use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

    #[RunTestsInSeparateProcesses]
    #[PreserveGlobalState(false)]
    final class ServerStatusSnapshotsTest extends IntegrationTestCase
    {
        protected static function ownedTables(): array
        {
            return ['servers', 'queue_jobs', 'server_online_hours'];
        }

        public function test_a_live_consumer_takes_the_refresh_and_the_request_never_queries(): void
        {
            $app = $this->bootApp('/');
            $app->get(DatabaseConnection::class)->getOrm();
            $this->setAside('queue_jobs', [], 'available_at', '2099-01-01 00:00:00');
            SWRQueue::flush();
            $server = $this->makeServer();

            RecordingServerQueryDriver::reset();
            $service = new ServerQueryService();
            $service->registerDriver('custom', RecordingServerQueryDriver::class);
            $query = new CachedServerQuery($service, cache());
            $snapshots = new ServerStatusSnapshots($query);
            $queue = $app->get(QueueService::class);

            cache()->delete('queue.worker.heartbeat');
            self::assertSame(0, $queue->drainBatch());
            self::assertTrue($queue->hasBackgroundConsumer());

            $snapshots->warm([$server]);

            self::assertSame(0, RecordingServerQueryDriver::$queryCalls, 'a game server is never asked in the request');
            self::assertFalse(SWRQueue::hasTasks(), 'and nothing runs after the response either');
            self::assertSame([], $snapshots->get($server->id), 'a cold server is unknown, not down');
            self::assertSame([['ids' => [$server->id]]], $this->queuedIds(), 'the worker gets the refresh as a job');

            $app->getContainer()->set(CachedServerQuery::class, $query);
            self::assertSame(1, $queue->drainBatch());
            self::assertSame(1, RecordingServerQueryDriver::$queryCalls);

            RecordingServerQueryDriver::reset();
            $snapshots->warm([$server]);
            $snapshot = $snapshots->get($server->id);
            self::assertTrue($snapshot['online']);
            self::assertSame(12, $snapshot['players']);
            self::assertSame(
                0,
                RecordingServerQueryDriver::$queryCalls,
                'the worker answer serves without asking again',
            );

            cache()->delete('admin.server.status.' . $server->id);
            $key = 'server_query.v1.' . $server->id . '.' . md5($server->ip . ':' . $server->port . ':' . $server->mod);
            $aged = $query->snapshot([$server])[$server->id];
            cache()->set($key, ['at' => time() - 60, 'r' => $aged], 3600);

            RecordingServerQueryDriver::reset();
            $snapshots->warm([$server]);

            self::assertSame(0, RecordingServerQueryDriver::$queryCalls, 'a stale answer is not refreshed inline');
            self::assertFalse(SWRQueue::hasTasks(), 'nor left to the HTTP worker after the response');
            self::assertTrue($snapshots->get($server->id)['online'], 'the stale answer still serves');
            self::assertSame(
                [['ids' => [$server->id]]],
                $this->queuedIds(),
                'the refresh is a job for the worker again',
            );

            // The one-process suite keeps this file's is_cli stub: no heartbeat left behind, later files behave as before.
            cache()->delete('queue.worker.heartbeat');
        }

        public function test_without_a_consumer_the_warm_up_still_queries_inline(): void
        {
            $app = $this->bootApp('/');
            $app->get(DatabaseConnection::class)->getOrm();
            $this->setAside('queue_jobs', [], 'available_at', '2099-01-01 00:00:00');
            SWRQueue::flush();
            $server = $this->makeServer();

            RecordingServerQueryDriver::reset();
            $service = new ServerQueryService();
            $service->registerDriver('custom', RecordingServerQueryDriver::class);
            $snapshots = new ServerStatusSnapshots(new CachedServerQuery($service, cache()));
            $queue = $app->get(QueueService::class);

            cache()->delete('queue.worker.heartbeat');
            self::assertFalse($queue->hasBackgroundConsumer());

            $snapshots->warm([$server]);

            self::assertSame(
                1,
                RecordingServerQueryDriver::$queryCalls,
                'the no-consumer fallback still fills the table',
            );
            self::assertFalse(SWRQueue::hasTasks(), 'a cold inline query leaves nothing for after the response');
            $snapshot = $snapshots->get($server->id);
            self::assertTrue($snapshot['online']);
            self::assertSame(12, $snapshot['players']);
        }

        private function makeServer(): Server
        {
            $server = new Server();
            $server->name = 'Warm-up snapshot ' . bin2hex(random_bytes(4));
            $server->ip = '127.0.0.1';
            $server->port = 27015;
            $server->mod = 'custom';
            $server->enabled = true;
            $server->createdAt = new DateTimeImmutable();
            $server->saveOrFail();

            return $server;
        }

        /** @return list<array<string, mixed>> */
        private function queuedIds(): array
        {
            $rows = $this->ownRows('queue_jobs', 'payload')->where('type', RefreshServerQueries::class)->fetchAll();

            return array_values(array_map(
                static fn(array $row): array => (array) json_decode((string) $row['payload'], true),
                $rows,
            ));
        }
    }
}
