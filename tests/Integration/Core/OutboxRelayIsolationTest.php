<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Queue\OutboxService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class OutboxRelayIsolationTest extends IntegrationTestCase
{
    public function test_failing_row_is_counted_and_later_rows_still_dispatch(): void
    {
        [$db, $bad, $good] = $this->rows(0);

        app(OutboxService::class)->relayBatch();

        self::assertNull($this->row($db, $bad)['dispatched_at']);
        self::assertSame(1, json_decode((string) $this->row($db, $bad)['payload'], true)['_relay_attempts']);
        self::assertNotNull($this->row($db, $good)['dispatched_at']);
    }

    public function test_row_is_parked_after_max_attempts(): void
    {
        [$db, $bad] = $this->rows(4);

        app(OutboxService::class)->relayBatch();

        self::assertNotNull($this->row($db, $bad)['dispatched_at']);
        self::assertSame(4, json_decode((string) $this->row($db, $bad)['payload'], true)['_relay_attempts']);
    }

    public function test_the_relay_lock_name_fits_mysql_whatever_the_database_is_called(): void
    {
        [$db] = $this->rows(0);
        if ($db->getDriver()->getType() !== 'MySQL') {
            self::markTestSkipped('MySQL named locks only');
        }
        $service = app(OutboxService::class);
        $acquire = new \ReflectionMethod($service, 'acquireRelayLock');
        $release = new \ReflectionMethod($service, 'releaseRelayLock');
        $name = '.' . $db->getPrefix() . 'outbox_events.relay';
        $held = static fn(): bool => (
            $db->query('SELECT IS_USED_LOCK(MD5(CONCAT(DATABASE(), ?))) = CONNECTION_ID() AS held', [
                $name,
            ])->fetch()['held'] === 1
        );

        self::assertTrue($acquire->invoke($service));
        try {
            self::assertTrue($held());
        } finally {
            $release->invoke($service);
        }
        self::assertFalse($held());
    }

    /** @return array{DatabaseInterface, int, int} */
    private function rows(int $priorAttempts): array
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $db = $app->get(DatabaseInterface::class);
        $db->delete('outbox_events')->run();

        $insert = static fn(array $payload): int => (int) $db
            ->insert('outbox_events')
            ->values(['event' => 'e', 'payload' => json_encode($payload), 'created_at' => date('Y-m-d H:i:s')])
            ->run();

        return [
            $db,
            $insert(['queue_job' => 'No\\Such\\Job', '_relay_attempts' => $priorAttempts]),
            $insert([]),
        ];
    }

    /** @return array<string, mixed> */
    private function row(DatabaseInterface $db, int $id): array
    {
        return $db->select()->from('outbox_events')->where('id', $id)->run()->fetch();
    }
}
