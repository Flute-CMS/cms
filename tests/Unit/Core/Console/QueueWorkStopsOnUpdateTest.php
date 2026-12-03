<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Console;

use Flute\Core\Runtime\UpdateGate;
use Flute\Tests\Support\FluteTestCase;

final class QueueWorkStopsOnUpdateTest extends FluteTestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/flute-queue-update-' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->base . 'storage/app/update', 0o775, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->base));
    }

    public function test_loop_ends_when_journal_applies(): void
    {
        $this->run2(UpdateGate::JOURNAL, '{"format": 1, "phase": "switch", "step": "drain"}');

        self::assertSame('2', file_get_contents($this->base . 'jobs'), 'left after the job in hand');
    }

    public function test_loop_ends_when_the_workers_are_told_to_restart(): void
    {
        $this->run2('storage/app/worker_generation', '42');

        self::assertSame('2', file_get_contents($this->base . 'jobs'));
    }

    private function run2(string $signalFile, string $body): void
    {
        $started = microtime(true);
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/Fixtures/queue-worker-update.php'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            [
                'SITE_BASE' => $this->base,
                'SIGNAL_FILE' => $signalFile,
                'SIGNAL_BODY' => $body,
                'WORKER_GENERATION_FILE' => '',
            ] + getenv(),
        );
        self::assertIsResource($process);
        $errors = (string) stream_get_contents($pipes[2]);

        self::assertSame(0, proc_close($process), $errors);
        self::assertLessThan(4.0, microtime(true) - $started, 'did not run until --max-time');
    }
}
