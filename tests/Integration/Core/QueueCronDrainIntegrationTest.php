<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Queue\DatabaseQueue;
use Flute\Core\Queue\QueueService;
use Flute\Tests\Integration\Core\Fixtures\RecordingQueueJob;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class QueueCronDrainIntegrationTest extends IntegrationTestCase
{
    public function test_drain_processes_queued_jobs_without_a_worker(): void
    {
        [$db, $queue, $service] = $this->bootQueue();
        $marker = $this->marker();

        try {
            $queue->push(RecordingQueueJob::class, ['marker' => $marker, 'n' => 1]);
            $queue->push(RecordingQueueJob::class, ['marker' => $marker, 'n' => 2]);
            $queue->push(RecordingQueueJob::class, ['marker' => $marker, 'n' => 3]);

            self::assertSame(3, $service->drainBatch());

            $handled = array_filter(
                RecordingQueueJob::$handled,
                static fn(array $payload): bool => ( $payload['marker'] ?? null ) === $marker,
            );
            self::assertCount(3, $handled, 'Every queued job must run during the cron drain.');
            self::assertSame(0, $this->pendingCount($db), 'Processed jobs must be deleted from queue_jobs.');
        } finally {
            $this->cleanup($db);
        }
    }

    public function test_drain_is_bounded_by_max_jobs(): void
    {
        [$db, $queue, $service] = $this->bootQueue();
        $marker = $this->marker();

        try {
            $queue->push(RecordingQueueJob::class, ['marker' => $marker, 'n' => 1]);
            $queue->push(RecordingQueueJob::class, ['marker' => $marker, 'n' => 2]);
            $queue->push(RecordingQueueJob::class, ['marker' => $marker, 'n' => 3]);

            self::assertSame(2, $service->drainBatch(2));
            self::assertSame(1, $this->pendingCount($db), 'Jobs beyond the cap must wait for the next tick.');

            self::assertSame(1, $service->drainBatch(2), 'The next tick must pick up the remainder.');
            self::assertSame(0, $this->pendingCount($db));
        } finally {
            $this->cleanup($db);
        }
    }

    public function test_poison_job_does_not_stop_the_batch(): void
    {
        [$db, $queue, $service] = $this->bootQueue();
        $marker = $this->marker();

        try {
            $queue->push(RecordingQueueJob::class, ['marker' => $marker, 'fail' => true]);
            $queue->push(RecordingQueueJob::class, ['marker' => $marker, 'n' => 2]);

            self::assertGreaterThanOrEqual(2, $service->drainBatch());

            $handled = array_filter(
                RecordingQueueJob::$handled,
                static fn(array $payload): bool => ( $payload['marker'] ?? null ) === $marker,
            );
            self::assertCount(1, $handled, 'The healthy job behind the poison job must still run.');

            $rows = $db->query(
                "SELECT `attempts`, `reserved_at` FROM `{$this->table($db)}` WHERE `type` = ?",
                [RecordingQueueJob::class],
            )->fetchAll();
            self::assertCount(1, $rows);
            self::assertGreaterThanOrEqual(1, (int) $rows[0]['attempts']);
            self::assertNull($rows[0]['reserved_at'], 'release() must un-reserve the failed job.');
        } finally {
            $this->cleanup($db);
        }
    }

    public function test_exhausted_job_is_moved_to_dead_letter(): void
    {
        [$db, $queue, $service] = $this->bootQueue();
        $marker = $this->marker();
        $dlqTable = $this->deadLetterTable($db);

        // Fresh test DBs may not have the DLQ table yet; the guarded core migration provisions it.
        if (!$db->hasTable('dead_letter_jobs')) {
            \app(\Flute\Core\Database\DatabaseConnection::class)->runMigrations();
        }
        self::assertTrue($db->hasTable('dead_letter_jobs'), 'Core migrations must create the DLQ table.');

        try {
            $queue->push(RecordingQueueJob::class, ['marker' => $marker, 'fail' => true]);

            // Drives attempts to MAX_ATTEMPTS (5): each cycle makes our row reservable again until it dead-letters.
            // A stray row of a concurrent run may still win the FIFO: it is requeued, not counted. Capped at 20 iterations against a livelock.
            $past = ( new \DateTimeImmutable('-1 minute') )->format('Y-m-d H:i:s');
            $ourAttempts = 0;
            for ($i = 0; $i < 20 && $ourAttempts < 6; $i++) {
                $db->execute(
                    "UPDATE `{$this->table($db)}` SET `available_at` = ? WHERE `type` = ? AND `reserved_at` IS NULL",
                    [$past, RecordingQueueJob::class],
                );

                $job = $queue->reserve();
                if ($job === null) {
                    break;
                }

                if ($job['type'] !== RecordingQueueJob::class) {
                    $queue->release((int) $job['id'], 'not ours, requeue');

                    continue;
                }

                $queue->release((int) $job['id'], 'forced failure #' . $ourAttempts);
                $ourAttempts++;
            }

            self::assertSame(0, $this->pendingCount($db), 'Exhausted job must leave queue_jobs.');

            $rows = $db->query("SELECT * FROM `{$dlqTable}` WHERE `type` = ?", [RecordingQueueJob::class])->fetchAll();

            self::assertCount(1, $rows, 'Exactly one DLQ row must exist for the exhausted job.');
            $row = $rows[0];

            self::assertSame(RecordingQueueJob::class, $row['type']);
            self::assertGreaterThanOrEqual(5, (int) $row['attempts']);
            self::assertNotEmpty($row['last_error']);
            self::assertNotEmpty($row['failed_at']);

            $payload = json_decode((string) $row['payload'], true);
            self::assertIsArray($payload);
            self::assertSame($marker, $payload['marker'] ?? null);
            self::assertTrue((bool) ( $payload['fail'] ?? false ));
        } finally {
            $this->cleanup($db);
            $db->execute("DELETE FROM `{$dlqTable}` WHERE `type` = ?", [RecordingQueueJob::class]);
        }
    }

    /**
     * @return array{0: DatabaseInterface, 1: DatabaseQueue, 2: QueueService}
     */
    private function bootQueue(): array
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $db = $app->get(DatabaseInterface::class);
        // The drain is FIFO over the whole table. Rows other tests left behind are dropped, not drained: a drained one
        // that fails (mail switched off) comes back after a few seconds of backoff and takes a slot mid-assertion.
        $db->execute("DELETE FROM `{$this->table($db)}`");

        return [$db, $app->get(DatabaseQueue::class), $app->get(QueueService::class)];
    }

    private function marker(): string
    {
        return 'phpunit_drain_' . bin2hex(random_bytes(6));
    }

    private function pendingCount(DatabaseInterface $db): int
    {
        $row = $db->query(
            "SELECT COUNT(*) AS c FROM `{$this->table($db)}` WHERE `type` = ?",
            [RecordingQueueJob::class],
        )->fetch();

        return is_array($row) ? (int) ( $row['c'] ?? 0 ) : 0;
    }

    private function cleanup(DatabaseInterface $db): void
    {
        $db->execute("DELETE FROM `{$this->table($db)}` WHERE `type` = ?", [RecordingQueueJob::class]);
    }

    private function table(DatabaseInterface $db): string
    {
        return (string) $db->getPrefix() . 'queue_jobs';
    }

    private function deadLetterTable(DatabaseInterface $db): string
    {
        return (string) $db->getPrefix() . 'dead_letter_jobs';
    }
}
