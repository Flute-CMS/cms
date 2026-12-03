<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ModulesManager;

use Flute\Core\ModulesManager\Actions\ModuleUninstall;
use Flute\Core\ModulesManager\Actions\ModuleUpdate;
use Flute\Tests\Support\FluteTestCase;
use RuntimeException;

final class ModuleUpdateSteppingTest extends FluteTestCase
{
    public function test_runs_only_steps_in_range_ordered_by_version(): void
    {
        $updater = new RecordingUpdater();

        ( new TestableModuleUpdate() )->exposedRunUpdates($updater, '1.0.9', '1.0.20');

        self::assertSame(['update_1_0_10', 'update_1_0_12', 'update_1_0_20'], $updater->calls);
    }

    public function test_double_digit_segments_are_compared_numerically(): void
    {
        $updater = new RecordingUpdater();

        ( new TestableModuleUpdate() )->exposedRunUpdates($updater, '1.0.2', '1.0.10');

        self::assertSame(['update_1_0_9', 'update_1_0_10'], $updater->calls);
    }

    public function test_no_steps_run_when_already_up_to_date(): void
    {
        $updater = new RecordingUpdater();

        ( new TestableModuleUpdate() )->exposedRunUpdates($updater, '1.0.20', '1.0.20');

        self::assertSame([], $updater->calls);
    }

    public function test_each_completed_step_is_persisted_and_a_failing_step_stops_the_run(): void
    {
        $updater = new RecordingUpdater();
        $updater->failOn = 'update_1_0_12';
        $persisted = [];
        $threw = false;

        try {
            ( new TestableModuleUpdate() )->exposedRunUpdates($updater, '1.0.9', '1.0.20', static function (
                string $v,
            ) use (&$persisted): void {
                $persisted[] = $v;
            });
        } catch (RuntimeException) {
            $threw = true;
        }

        self::assertTrue($threw);
        // 1.0.10 is recorded as it completes (a killed process resumes after it); 1.0.12 failed and is not.
        self::assertSame(['1.0.10'], $persisted);
    }

    public function test_invalid_module_key_is_rejected_before_any_work(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Invalid module key '../Evil'");

        ( new class extends ModuleUninstall {
            public function exposedGuard(string $key): void
            {
                $this->guardModuleKey($key);
            }
        } )->exposedGuard('../Evil');
    }
}

final class TestableModuleUpdate extends ModuleUpdate
{
    public function exposedRunUpdates(object $updater, string $current, string $new, ?callable $onStepDone = null): void
    {
        $this->runUpdates($updater, $current, $new, $onStepDone);
    }
}

final class RecordingUpdater
{
    public array $calls = [];

    public ?string $failOn = null;

    public function update_1_0_2(): void
    {
        $this->calls[] = __FUNCTION__;
    }

    public function update_1_0_9(): void
    {
        $this->calls[] = __FUNCTION__;
    }

    public function update_1_0_10(): void
    {
        $this->calls[] = __FUNCTION__;
    }

    public function update_1_0_12(): void
    {
        if ($this->failOn === __FUNCTION__) {
            throw new RuntimeException('step failed');
        }

        $this->calls[] = __FUNCTION__;
    }

    public function update_1_0_20(): void
    {
        $this->calls[] = __FUNCTION__;
    }

    public function update_2_0_0(): void
    {
        $this->calls[] = __FUNCTION__;
    }

    public function notAnUpdateMethod(): void
    {
        $this->calls[] = __FUNCTION__;
    }
}
