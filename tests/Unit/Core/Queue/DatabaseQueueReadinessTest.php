<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Queue;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Queue\DatabaseQueue;
use Flute\Tests\Support\FluteTestCase;
use RuntimeException;

/**
 * isReady() gates the cron drain and must fail closed: a missing table or broken connection is a silent no-op.
 */
final class DatabaseQueueReadinessTest extends FluteTestCase
{
    public function test_ready_when_queue_jobs_table_exists(): void
    {
        $database = $this->createMock(DatabaseInterface::class);
        $database->expects(self::once())->method('hasTable')->with('queue_jobs')->willReturn(true);

        self::assertTrue(( new DatabaseQueue($database) )->isReady());
    }

    public function test_not_ready_when_table_is_missing(): void
    {
        $database = $this->createMock(DatabaseInterface::class);
        $database->method('hasTable')->willReturn(false);

        self::assertFalse(( new DatabaseQueue($database) )->isReady());
    }

    public function test_fails_closed_when_lookup_throws(): void
    {
        $database = $this->createMock(DatabaseInterface::class);
        $database->method('hasTable')->willThrowException(new RuntimeException('connection gone'));

        self::assertFalse(( new DatabaseQueue($database) )->isReady());
    }
}
