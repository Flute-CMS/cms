<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Scheduler;

use Flute\Core\Scheduler\Legacy\LegacyScheduler;
use Flute\Core\Scheduler\TaskScheduler;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use TypeError;

final class LegacySchedulerTest extends FluteTestCase
{
    private TaskScheduler $tasks;

    private LegacyScheduler $scheduler;

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/Support/logs_stub.php';
    }

    protected function setUp(): void
    {
        $this->tasks = new TaskScheduler(sys_get_temp_dir() . '/flute-legacy-sched-' . bin2hex(random_bytes(4)));
        $this->scheduler = new LegacyScheduler($this->tasks);
    }

    public function test_daily_string_time_becomes_cron(): void
    {
        $this->scheduler->call(static fn() => null, [], 'a')->daily('04:00');
        $this->scheduler->call(static fn() => null, [], 'b')->daily('4:00');
        $this->scheduler->call(static fn() => null, [], 'c')->daily('23:59');

        self::assertSame('0 4 * * *', $this->expression('a'));
        self::assertSame('0 4 * * *', $this->expression('b'));
        self::assertSame('59 23 * * *', $this->expression('c'));
    }

    /** @return iterable<string, array{string, list<int|string>, string}> */
    public static function legacyForms(): iterable
    {
        yield 'every minute' => ['everyMinute', [], '* * * * *'];
        yield 'every 5 minutes' => ['everyMinute', [5], '*/5 * * * *'];
        yield 'hourly' => ['hourly', [], '0 * * * *'];
        yield 'hourly at 15' => ['hourly', [15], '15 * * * *'];
        yield 'daily' => ['daily', [], '0 0 * * *'];
        yield 'daily 8 30' => ['daily', [8, 30], '30 8 * * *'];
        yield 'weekly' => ['weekly', [], '0 0 * * 0'];
        yield 'weekly 1 3 0' => ['weekly', [1, 3, 0], '0 3 * * 1'];
        yield 'weekly with time' => ['weekly', [5, '18:45'], '45 18 * * 5'];
        yield 'monthly' => ['monthly', [], '0 0 1 * *'];
        yield 'monthly with time' => ['monthly', [2, 10, '06:00'], '0 6 10 2 *'];
        yield 'weekday name' => ['sunday', [3], '0 3 * * 0'];
        yield 'month name' => ['march', [5, 1, 30], '30 1 5 3 *'];
        yield 'raw cron' => ['at', ['*/10 * * * *'], '*/10 * * * *'];
    }

    /** @param list<int|string> $args */
    #[DataProvider('legacyForms')]
    public function test_each_legacy_schedule_form_maps_to_cron(string $method, array $args, string $cron): void
    {
        $this->scheduler->call(static fn() => null, [], 'form')->{$method}(...$args);

        self::assertSame($cron, $this->expression('form'));
    }

    public function test_out_of_range_schedule_is_refused_like_before(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->scheduler->call(static fn() => null, [], 'bad')->daily(24);
    }

    public function test_unknown_fluent_calls_are_ignored(): void
    {
        $this->scheduler
            ->call(static fn() => null, [], 'x')
            ->onlyOne()
            ->then(static fn() => null)
            ->output('/dev/null')
            ->daily();

        self::assertSame('0 0 * * *', $this->expression('x'));
    }

    public function test_unsupported_scheduler_calls_are_ignored(): void
    {
        $this->scheduler->php('/some/script.php')->at('* * * * *');
        $this->scheduler->raw('ls')->everyMinute();
        $this->scheduler->clearJobs();

        self::assertSame([], $this->scheduler->run());
        self::assertSame([], $this->tasks->all());
    }

    public function test_two_closures_get_two_names_and_repeat_gets_one(): void
    {
        $a = static fn() => 1;
        $b = static fn() => 2;
        $this->scheduler->call($a)->daily();
        $this->scheduler->call($b)->daily();
        $this->scheduler->call($a)->daily();

        self::assertCount(2, $this->tasks->all());
    }

    public function test_closures_from_one_line_in_a_loop_get_their_own_names(): void
    {
        $this->registerTicks(['first', 'second', 'third']);
        $this->registerTicks(['first', 'second']);

        self::assertCount(3, $this->tasks->all());
    }

    public function test_the_same_registration_gets_the_same_name_in_another_process(): void
    {
        $this->registerTicks([new \ArrayObject()]);
        $first = array_keys($this->tasks->all());

        $this->setUp();
        $this->registerTicks([new \ArrayObject()]);

        self::assertSame($first, array_keys($this->tasks->all()));
    }

    public function test_job_runs_the_callable_with_its_arguments(): void
    {
        $seen = [];
        $this->scheduler
            ->call(
                static function (string $a, int $b) use (&$seen): void {
                    $seen = [$a, $b];
                },
                ['x', 2],
                'args',
            )
            ->everyMinute();

        $this->tasks->get('legacy.args')?->invoke();

        self::assertSame(['x', 2], $seen);
    }

    public function test_failing_job_reaches_the_scheduler_as_a_failure(): void
    {
        $this->scheduler
            ->call(
                static function (): void {
                    throw new TypeError('boom');
                },
                [],
                'f',
            )
            ->everyMinute();

        $task = $this->tasks->get('legacy.f');
        self::assertNotNull($task);
        self::assertSame(TaskScheduler::STATUS_FAILED, $this->tasks->run($task));

        $this->expectException(TypeError::class);
        $task->invoke();
    }

    /** @param list<mixed> $ticks */
    private function registerTicks(array $ticks): void
    {
        foreach ($ticks as $tick) {
            $this->scheduler->call(static fn() => $tick)->everyMinute();
        }
    }

    private function expression(string $id): string
    {
        $task = $this->tasks->get('legacy.' . $id);
        self::assertNotNull($task, "task legacy.{$id} is not registered");

        return $task->expression();
    }
}
