<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Cache\CacheKeys;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Server;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Syncs carrying one event id in the same instant: with Redis exactly one takes the event (CI has Redis;
 * locally: REDIS_HOST=127.0.0.1 REDIS_PORT=… with any Redis 6+).
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class GameLinkEventRaceIntegrationTest extends IntegrationTestCase
{
    private const WORKERS = 8;

    private ?int $serverId = null;

    protected function tearDown(): void
    {
        if ($this->serverId !== null) {
            db()->delete('servers', ['id' => $this->serverId])->run();
            cache()->delete(CacheKeys::linkServer($this->serverId));
        }

        parent::tearDown();
    }

    public function test_one_event_id_sent_at_once_is_taken_once(): void
    {
        if ((string) getenv('REDIS_HOST') === '') {
            self::markTestSkipped('No Redis in this environment (REDIS_HOST is not set).');
        }

        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $server = new Server();
        $server->name = 'PHPUnit Race ' . bin2hex(random_bytes(3));
        $server->ip = '127.0.0.1';
        $server->port = 27015;
        $server->mod = 'minecraft';
        $server->saveOrFail();
        $this->serverId = $server->id;

        $startAt = (string) ( microtime(true) + 2.5 );
        $eventId = bin2hex(random_bytes(8));
        $procs = [];
        $pipes = [];
        for ($i = 0; $i < self::WORKERS; $i++) {
            $procs[$i] = proc_open(
                [
                    PHP_BINARY,
                    __DIR__ . '/Fixtures/link-event-race-worker.php',
                    $startAt,
                    (string) $server->id,
                    $eventId,
                ],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes[$i],
                null,
                ['CACHE_DRIVER' => 'redis'] + getenv(),
            );
        }

        $out = [];
        foreach ($procs as $i => $proc) {
            $out[] = trim((string) stream_get_contents($pipes[$i][1])) ?: trim((string) stream_get_contents(
                $pipes[$i][2],
            ));
            proc_close($proc);
        }

        sort($out);
        self::assertSame([...array_fill(0, self::WORKERS - 1, '0:1'), '1:0'], $out);
    }
}
