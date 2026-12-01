<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\Cache\SWRQueue;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Integrations\ExternalApi;
use Flute\Core\Integrations\ExternalApiRegistry;
use Flute\Core\Queue\DatabaseQueue;
use Flute\Core\Queue\QueueService;
use Flute\Core\ServerQuery\CachedServerQuery;
use Flute\Core\ServerQuery\RefreshServerQueries;
use Flute\Core\ServerQuery\ServerQueryService;
use Flute\Core\Servers\FetchMapPicture;
use Flute\Core\Servers\MapPictures;
use Flute\Core\Servers\ServerPlayerHistory;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Unit\Core\ServerQuery\RecordingServerQueryDriver;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\NullLogger;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ServerDisplayQueueTest extends IntegrationTestCase
{
    protected static function ownedTables(): array
    {
        return ['servers', 'queue_jobs'];
    }

    public function test_a_server_snapshot_queues_once_and_serves_the_worker_result(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $this->setAside('queue_jobs', [], 'available_at', '2099-01-01 00:00:00');
        config()->set('queue.default', 'sync');
        $server = new Server();
        $server->name = 'Public display queue';
        $server->ip = '127.0.0.1';
        $server->port = 27015;
        $server->mod = 'custom';
        $server->enabled = true;
        $server->createdAt = new DateTimeImmutable();
        $server->saveOrFail();

        RecordingServerQueryDriver::reset();
        $service = new ServerQueryService();
        $service->registerDriver('custom', RecordingServerQueryDriver::class);
        $status = new CachedServerQuery($service, cache());
        $queue = $app->get(QueueService::class);
        cache()->delete('queue.worker.heartbeat');
        self::assertFalse($queue->hasBackgroundConsumer());
        self::assertTrue($status->forDisplay([$server])[$server->id]->online);
        self::assertSame(1, RecordingServerQueryDriver::$queryCalls);
        $key = 'server_query.v1.' . $server->id . '.' . md5($server->ip . ':' . $server->port . ':' . $server->mod);
        cache()->delete($key);
        RecordingServerQueryDriver::reset();
        self::assertSame(0, $queue->drainBatch());
        self::assertTrue($queue->hasBackgroundConsumer());
        self::assertSame([], $status->snapshot([$server], queueRefresh: true));
        self::assertSame([], $status->snapshot([$server], queueRefresh: true));
        self::assertSame(0, RecordingServerQueryDriver::$queryCalls);

        $payload = $this->queuedPayloads(RefreshServerQueries::class);
        self::assertSame([['ids' => [$server->id]]], $payload);
        $app->getContainer()->set(CachedServerQuery::class, $status);
        self::assertSame(1, $queue->drainBatch());
        self::assertSame([], $this->queuedPayloads(RefreshServerQueries::class));
        self::assertTrue($status->snapshot([$server], queueRefresh: true)[$server->id]->online);
        $app->get(DatabaseQueue::class)->push(RefreshServerQueries::class, $payload[0]);
        self::assertSame(1, $queue->drainBatch());
        self::assertSame(1, RecordingServerQueryDriver::$queryCalls);

        $result = $status->snapshot([$server])[$server->id];
        cache()->set($key, ['at' => time() - 30, 'r' => $result], 3600);
        self::assertTrue($status->snapshot([$server], queueRefresh: true)[$server->id]->online);
        self::assertSame($payload, $this->queuedPayloads(RefreshServerQueries::class));
        $reserved = $app->get(DatabaseQueue::class)->reserve();
        self::assertNotNull($reserved);
        self::assertTrue($status->snapshot([$server], queueRefresh: true)[$server->id]->online);
        self::assertSame($payload, $this->queuedPayloads(RefreshServerQueries::class));
        $app->get(DatabaseQueue::class)->release($reserved['id'], 'test retry');
        self::assertTrue($status->snapshot([$server], queueRefresh: true)[$server->id]->online);
        self::assertSame($payload, $this->queuedPayloads(RefreshServerQueries::class));
        db()->update('queue_jobs', ['available_at' => '2000-01-01 00:00:00'], ['id' => $reserved['id']])->run();
        self::assertSame(1, $queue->drainBatch());
        self::assertSame(2, RecordingServerQueryDriver::$queryCalls);
    }

    public function test_an_unknown_map_preview_queues_a_single_download_in_sync_mode(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $this->setAside('queue_jobs', [], 'available_at', '2099-01-01 00:00:00');
        config()->set('queue.default', 'sync');
        $name = 'de_phpunit_' . bin2hex(random_bytes(6));
        $id = (string) random_int(1000000, 99999999);
        $map = 'workshop/' . $id . '/' . $name;
        $registry = new ExternalApiRegistry();
        $registry->register('steam', 'https://api.example.test');
        $mock = new MockHandler([new Response(200, [], '{"response":{"publishedfiledetails":[]}}')]);
        $app->getContainer()->set(ExternalApi::class, new ExternalApi($registry, handler: $mock));

        cache()->delete('queue.worker.heartbeat');
        self::assertNull(MapPictures::url('730', $map));
        self::assertTrue(SWRQueue::hasTasks());
        self::assertSame([], $this->queuedPayloads(FetchMapPicture::class));
        self::assertCount(1, $mock);
        SWRQueue::flush();

        $queue = $app->get(QueueService::class);
        self::assertSame(0, $queue->drainBatch());
        self::assertNull(MapPictures::url('730', $map));
        self::assertNull(MapPictures::url('730', $map));
        self::assertFalse(SWRQueue::hasTasks());
        self::assertCount(1, $mock);
        self::assertSame(
            [['id' => $id, 'mod' => '730', 'name' => $name]],
            $this->queuedPayloads(FetchMapPicture::class),
        );

        self::assertSame(1, $app->get(QueueService::class)->drainBatch());
        self::assertCount(0, $mock);
        self::assertTrue(cache()->has('map_picture.tried.730.' . $name));
        self::assertNull(MapPictures::url('730', $map));
        self::assertSame([], $this->queuedPayloads(FetchMapPicture::class));
    }

    public function test_latest_sample_for_multiple_servers_is_one_query(): void
    {
        $this->bootApp('/')->get(DatabaseConnection::class)->getOrm();
        $now = ServerPlayerHistory::bucket(time());
        $ids = [];
        for ($i = 0; $i < 3; ++$i) {
            $server = new Server();
            $server->name = 'Grouped sample ' . $i;
            $server->ip = '127.0.0.1';
            $server->port = 27015 + $i;
            $server->mod = 'custom';
            $server->enabled = true;
            $server->createdAt = new DateTimeImmutable();
            $server->saveOrFail();
            $ids[] = $server->id;
        }

        ServerPlayerHistory::record($ids[0], 0, $now);
        ServerPlayerHistory::record($ids[0], 2, $now - 3600);
        ServerPlayerHistory::record($ids[1], 3, $now - 7200);
        ServerPlayerHistory::record($ids[2], 4, $now - ( 91 * 86400 ));

        $logger = new class() extends AbstractLogger {
            public int $reads = 0;

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                if (str_starts_with((string) $message, 'SELECT ')) {
                    ++$this->reads;
                }
            }
        };
        $driver = db()->getDriver();
        self::assertInstanceOf(LoggerAwareInterface::class, $driver);
        $driver->setLogger($logger);
        try {
            $latest = ServerPlayerHistory::latestByServer($ids, $now);
            ksort($latest);
            self::assertSame([$ids[0] => $now, $ids[1] => $now - 7200], $latest);
            self::assertSame([], ServerPlayerHistory::latestByServer([], $now));
            self::assertSame(1, $logger->reads);
        } finally {
            $driver->setLogger(new NullLogger());
            foreach ($ids as $id) {
                db()->delete(ServerPlayerHistory::TABLE, ['server_id' => $id])->run();
            }
        }
    }

    /** @return list<array<string, mixed>> */
    private function queuedPayloads(string $type): array
    {
        $rows = db()
            ->select('payload')
            ->from('queue_jobs')
            ->where('type', $type)
            ->where('id', '>', $this->rowMark('queue_jobs'))
            ->fetchAll();

        // A native JSON column (MySQL) stores object keys in its own order: compare them sorted.
        return array_values(array_map(static function (array $row): array {
            $payload = json_decode($row['payload'], true, flags: JSON_THROW_ON_ERROR);
            ksort($payload);

            return $payload;
        }, $rows));
    }
}
