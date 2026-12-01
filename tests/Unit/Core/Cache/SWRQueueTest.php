<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Cache;

use Flute\Core\Cache\SWRQueue;
use Flute\Core\Console\Command\RunCronCommand;
use Flute\Core\Resilience\Locks;
use Flute\Core\Scheduler\TaskScheduler;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class SWRQueueTest extends FluteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Locks::via(false);
        SWRQueue::flush();
    }

    protected function tearDown(): void
    {
        SWRQueue::flush();
        Locks::via(null);

        parent::tearDown();
    }

    public function test_run_clears_in_memory_tasks_after_limit_is_reached(): void
    {
        $executed = [];

        SWRQueue::queue('first', static function () use (&$executed): void {
            $executed[] = 'first';
        });
        SWRQueue::queue('second', static function () use (&$executed): void {
            $executed[] = 'second';
        });

        SWRQueue::run(limit: 1);

        self::assertSame(['first'], $executed);
        self::assertFalse(SWRQueue::hasTasks());
    }

    public function test_a_task_held_by_another_process_does_not_drop_a_different_one(): void
    {
        // Both ids fell into the same one of the former 32 shared slots.
        $busy = 'database.force_refresh_schema';
        $free = 'server_query.batch.44';
        $held = Locks::acquire('swr.' . $busy, 30);
        self::assertNotNull($held);

        $executed = [];
        SWRQueue::queue($busy, static function () use (&$executed): void {
            $executed[] = 'busy';
        });
        SWRQueue::queue($free, static function () use (&$executed): void {
            $executed[] = 'free';
        });

        try {
            SWRQueue::run();
        } finally {
            $held->release();
        }

        self::assertSame(['free'], $executed);
    }

    public function test_flush_allows_queueing_after_previous_run(): void
    {
        $executed = [];

        SWRQueue::queue('first', static function () use (&$executed): void {
            $executed[] = 'first';
        });
        SWRQueue::run();

        SWRQueue::flush();
        SWRQueue::queue('second', static function () use (&$executed): void {
            $executed[] = 'second';
        });
        SWRQueue::run();

        self::assertSame(['first', 'second'], $executed);
        self::assertFalse(SWRQueue::hasTasks());
    }

    public function test_cron_run_drains_what_its_tasks_queued(): void
    {
        $dir = sys_get_temp_dir() . '/flute_cron_swr_' . getmypid();
        $scheduler = new TaskScheduler($dir);
        $executed = [];
        $scheduler->add('phpunit.queues', static function () use (&$executed): void {
            SWRQueue::queue('phpunit.revalidate', static function () use (&$executed): void {
                $executed[] = 'revalidated';
            });
        })->everyMinute();

        $tester = new CommandTester(new RunCronCommand($scheduler));
        $tester->execute([]);

        array_map(unlink(...), glob($dir . '/*') ?: []);
        @rmdir($dir);

        self::assertSame(['revalidated'], $executed, $tester->getDisplay());
        self::assertFalse(SWRQueue::hasTasks());
        self::assertSame(0, $tester->getStatusCode());
    }

    public function test_cron_run_exits_non_zero_when_a_task_failed(): void
    {
        $dir = sys_get_temp_dir() . '/flute_cron_fail_' . getmypid();
        $scheduler = new TaskScheduler($dir);
        $scheduler->add('phpunit.broken', static function (): void {
            throw new \RuntimeException('broken task');
        })->everyMinute();

        $tester = new CommandTester(new RunCronCommand($scheduler));
        $tester->execute([]);

        array_map(unlink(...), glob($dir . '/*') ?: []);
        @rmdir($dir);

        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    }
}
