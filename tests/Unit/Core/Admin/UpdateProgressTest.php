<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Update\Support\UpdateProgress;
use PHPUnit\Framework\TestCase;

/** Step derivation of the update center progress view ({@see UpdateProgress::view()}). */
final class UpdateProgressTest extends TestCase
{
    private const NOW = 1_000_000;

    /** @return list<string> */
    private static function states(array $view): array
    {
        return array_column($view['steps'], 'state');
    }

    public function test_queued_run_has_every_step_pending(): void
    {
        $view = UpdateProgress::view(['status' => 'queued', 'step' => null, 'started' => self::NOW], self::NOW);

        self::assertSame('queued', $view['status']);
        self::assertSame(array_fill(0, 5, 'pending'), self::states($view));
        self::assertSame(0, $view['percent']);
        self::assertSame(1, $view['index']);
    }

    public function test_running_step_is_current_and_earlier_ones_done(): void
    {
        $view = UpdateProgress::view([
            'status' => 'running',
            'step' => 'backup',
            'started' => self::NOW - 30,
        ], self::NOW);

        self::assertSame(['done', 'done', 'current', 'pending', 'pending'], self::states($view));
        self::assertSame(3, $view['index']);
        self::assertSame(50, $view['percent']);
        self::assertSame(30, $view['elapsed']);
    }

    public function test_failed_step_is_marked_failed(): void
    {
        $view = UpdateProgress::view([
            'status' => 'failed',
            'step' => 'apply',
            'started' => self::NOW - 40,
            'updated' => self::NOW - 10,
        ], self::NOW);

        self::assertSame(['done', 'done', 'done', 'failed', 'pending'], self::states($view));
        self::assertSame(30, $view['elapsed']);
    }

    public function test_done_run_has_every_step_done(): void
    {
        $view = UpdateProgress::view([
            'status' => 'done',
            'step' => 'migrate',
            'started' => self::NOW - 5,
            'updated' => self::NOW,
        ], self::NOW);

        self::assertSame(array_fill(0, 5, 'done'), self::states($view));
        self::assertSame(100, $view['percent']);
        self::assertSame(5, $view['index']);
    }
}
