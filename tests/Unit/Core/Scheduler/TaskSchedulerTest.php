<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Scheduler;

use DateTimeImmutable;
use Flute\Core\Scheduler\ScheduledTask;
use Flute\Core\Scheduler\TaskScheduler;
use Flute\Core\Services\FileLockService;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;
use RuntimeException;

final class TaskSchedulerTest extends FluteTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/flute-sched-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
    }

    public function test_due_calculation_follows_expression_and_catches_up_missed_slots(): void
    {
        $hourly = ( new ScheduledTask('t', static fn() => null) )->hourly();
        $at = static fn(string $s): DateTimeImmutable => new DateTimeImmutable($s);

        // Never run: only on its slot.
        self::assertTrue($hourly->isDue($at('2026-01-01 10:00:20'), null));
        self::assertFalse($hourly->isDue($at('2026-01-01 10:01:00'), null));

        // Already ran this slot → not again in the same minute or later that hour.
        self::assertFalse($hourly->isDue($at('2026-01-01 10:00:50'), $at('2026-01-01 10:00:20')));
        self::assertFalse($hourly->isDue($at('2026-01-01 10:59:00'), $at('2026-01-01 10:00:20')));

        // Missed the 11:00 slot (cron down) → runs once at the next tick.
        self::assertTrue($hourly->isDue($at('2026-01-01 11:07:00'), $at('2026-01-01 10:00:20')));

        $daily = ( new ScheduledTask('d', static fn() => null) )->daily('03:30');
        self::assertSame('30 3 * * *', $daily->expression());
        self::assertSame('2026-01-02 03:30', $daily->nextRunAt($at('2026-01-01 04:00:00'))->format('Y-m-d H:i'));
        self::assertSame(
            '*/5 * * * *',
            (new ScheduledTask('e', static fn() => null))
                ->everyMinutes(5)
                ->expression(),
        );
    }

    public function test_invalid_expression_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ( new ScheduledTask('bad', static fn() => null) )->cron('every day please');
    }

    public function test_a_daily_time_outside_the_clock_is_rejected(): void
    {
        self::assertSame(
            '59 23 * * *',
            (new ScheduledTask('late', static fn() => null))
                ->daily('23:59')
                ->expression(),
        );

        $this->expectException(InvalidArgumentException::class);
        ( new ScheduledTask('bad', static fn() => null) )->daily('24:00');
    }

    public function test_runs_due_tasks_once_per_slot_and_records_state(): void
    {
        $scheduler = new TaskScheduler($this->dir);
        $runs = 0;
        $scheduler->add('counter', static function () use (&$runs): void {
            $runs++;
        });

        $now = new DateTimeImmutable('2026-01-01 10:00:05 UTC');
        self::assertSame(['counter' => TaskScheduler::STATUS_OK], $scheduler->runDue($now));
        self::assertSame([], $scheduler->runDue($now->modify('+30 seconds')));
        self::assertSame(['counter' => TaskScheduler::STATUS_OK], $scheduler->runDue($now->modify('+1 minute')));
        self::assertSame(2, $runs);

        $state = $scheduler->state('counter');
        self::assertSame(TaskScheduler::STATUS_OK, $state['status']);
        self::assertSame('2026-01-01T10:01:05+00:00', $state['last_run_at']);
        self::assertFalse($scheduler->isCronStale($now->modify('+2 minutes')));
        self::assertTrue($scheduler->isCronStale($now->modify('+10 minutes')));
    }

    public function test_a_task_an_overlapping_tick_already_ran_is_not_run_again(): void
    {
        $now = new DateTimeImmutable('2026-01-01 03:30:05 UTC');
        $other = new TaskScheduler($this->dir);
        $tick = new TaskScheduler($this->dir);
        $runs = 0;
        $other->add('b.nightly', static function () use (&$runs): void {
            $runs++;
        })->daily('03:30');
        $tick->add('a.slow', static function () use ($other, $now): void {
            $other->runDue($now);
        });
        $tick->add('b.nightly', static function () use (&$runs): void {
            $runs++;
        })->daily('03:30');

        $results = $tick->runDue($now);

        self::assertSame(1, $runs);
        self::assertSame(TaskScheduler::STATUS_SKIPPED, $results['b.nightly']);
    }

    public function test_a_task_marked_last_runs_after_the_others_whatever_its_registration_order(): void
    {
        $scheduler = new TaskScheduler($this->dir);
        $order = [];
        $scheduler->add('long-poll', static function () use (&$order): void {
            $order[] = 'long-poll';
        })->last();
        $scheduler->add('payments', static function () use (&$order): void {
            $order[] = 'payments';
        });

        $scheduler->runDue(new DateTimeImmutable('2026-01-01 10:00:00'));

        self::assertSame(['payments', 'long-poll'], $order);
    }

    public function test_failing_task_is_isolated_from_the_rest(): void
    {
        $scheduler = new TaskScheduler($this->dir);
        $after = false;
        $scheduler->add('boom', static function (): void {
            throw new RuntimeException('kaboom');
        });
        $scheduler->add('after', static function () use (&$after): void {
            $after = true;
        });

        $results = $scheduler->runDue(new DateTimeImmutable('2026-01-01 10:00:00'));

        self::assertSame(['boom' => 'failed', 'after' => 'ok'], $results);
        self::assertTrue($after);
        self::assertSame('kaboom', $scheduler->state('boom')['error']);
        self::assertFalse($scheduler->isRunning('boom'), 'lock must be released after a failure');
    }

    public function test_a_run_killed_by_a_fatal_is_recorded_and_no_longer_blocks_the_tasks_behind_it(): void
    {
        $script = $this->dir . '-child.php';
        file_put_contents($script, sprintf(
            '<?php require %s; $s = new Flute\Core\Scheduler\TaskScheduler(%s);'
            . ' $s->add("oom", static function (): void { $a = []; while (true) { $a[] = str_repeat("x", 1 << 20); } });'
            . ' $s->add("after", static function (): void { file_put_contents(%s, "ran"); });'
            . ' $s->runDue(new DateTimeImmutable("2026-01-01 10:00:05 UTC"));',
            var_export(self::projectPath('vendor/autoload.php'), true),
            var_export($this->dir, true),
            var_export($this->dir . '/after.txt', true),
        ));

        exec(escapeshellarg(PHP_BINARY) . ' -d memory_limit=32M ' . escapeshellarg($script) . ' 2>&1', $output, $code);
        @unlink($script);

        self::assertNotSame(0, $code, 'the child must die on the memory limit');
        self::assertFileDoesNotExist($this->dir . '/after.txt');

        $scheduler = new TaskScheduler($this->dir);
        $state = $scheduler->state('oom');
        self::assertSame(TaskScheduler::STATUS_FAILED, $state['status']);
        self::assertTrue($state['crashed']);
        self::assertStringContainsString('Allowed memory size', $state['error']);

        $order = [];
        $scheduler->add('oom', static function () use (&$order): void {
            $order[] = 'oom';
        });
        $scheduler->add('after', static function () use (&$order): void {
            $order[] = 'after';
        });
        $scheduler->runDue(new DateTimeImmutable('2026-01-01 10:01:05 UTC'));

        self::assertSame(['after', 'oom'], $order);
        self::assertArrayNotHasKey('crashed', $scheduler->state('oom'));
    }

    public function test_a_run_left_marked_running_by_a_dead_process_is_settled_as_failed(): void
    {
        mkdir($this->dir, 0o775, true);
        file_put_contents($this->dir . '/hourly.json', json_encode([
            'status' => TaskScheduler::STATUS_RUNNING,
            'started_at' => '2026-01-01T10:00:00+00:00',
        ]));
        $scheduler = new TaskScheduler($this->dir);
        $ran = false;
        $scheduler->add('hourly', static function () use (&$ran): void {
            $ran = true;
        })->hourly();

        self::assertSame([], $scheduler->runDue(new DateTimeImmutable('2026-01-01 10:05:00 UTC')));
        self::assertFalse($ran);
        self::assertSame(TaskScheduler::STATUS_FAILED, $scheduler->state('hourly')['status']);
        self::assertSame('2026-01-01T10:00:00+00:00', $scheduler->state('hourly')['last_run_at']);
    }

    public function test_overlapping_run_is_skipped_while_the_lock_is_held(): void
    {
        $scheduler = new TaskScheduler($this->dir);
        $ran = false;
        $task = $scheduler->add('slow', static function () use (&$ran): void {
            $ran = true;
        });

        // Simulate a previous tick still running the task.
        $held = FileLockService::acquireLock($this->dir . '/slow.lock');
        self::assertNotFalse($held);

        try {
            self::assertTrue($scheduler->isRunning('slow'));
            self::assertSame(TaskScheduler::STATUS_SKIPPED, $scheduler->run($task));
            self::assertFalse($ran);
            self::assertSame([], $scheduler->state('slow'), 'a skipped run must not advance last_run_at');
        } finally {
            FileLockService::releaseLock($held);
        }

        self::assertSame(TaskScheduler::STATUS_OK, $scheduler->run($task));
        self::assertTrue($ran);
    }
}
