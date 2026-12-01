<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Console;

use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

/**
 * The worker as a real process: the signals and the time limit are what a supervisor or `docker stop` sends.
 */
#[RequiresPhpExtension('pcntl')]
#[RequiresPhpExtension('posix')]
final class QueueWorkCommandSignalTest extends FluteTestCase
{
    private string $marker;

    /** @var resource|null */
    private $worker;

    protected function setUp(): void
    {
        $this->marker = sys_get_temp_dir() . '/flute-queue-worker-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        if (is_resource($this->worker)) {
            proc_terminate($this->worker, SIGKILL);
            proc_close($this->worker);
        }

        @unlink($this->marker . '.started');
        @unlink($this->marker . '.finished');
    }

    public function test_sigterm_lets_the_job_in_hand_finish_and_the_worker_exits_cleanly(): void
    {
        $pid = $this->start(['--sleep=30'], jobSeconds: 1.5);
        self::assertTrue($this->waitUntil(fn(): bool => is_file($this->marker . '.started')), 'the job started');

        posix_kill($pid, SIGTERM);

        self::assertSame(0, $this->exitCode(), 'stopped by the signal, not killed by it');
        self::assertFileExists($this->marker . '.finished');
    }

    public function test_sigint_ends_an_idle_worker_at_once(): void
    {
        $pid = $this->start(['--sleep=30'], jobSeconds: 0.0);
        self::assertTrue($this->waitUntil(fn(): bool => is_file($this->marker . '.finished')));
        usleep(300_000);

        $sent = microtime(true);
        posix_kill($pid, SIGINT);

        self::assertSame(0, $this->exitCode());
        self::assertLessThan(5.0, microtime(true) - $sent, 'did not sit out the 30 s sleep');
    }

    public function test_max_time_ends_the_worker_by_itself(): void
    {
        $this->start(['--sleep=1', '--max-time=1'], jobSeconds: 0.0);

        self::assertSame(0, $this->exitCode());
    }

    /**
     * @param list<string> $arguments
     */
    private function start(array $arguments, float $jobSeconds): int
    {
        $worker = proc_open(
            [PHP_BINARY, __DIR__ . '/Fixtures/queue-worker.php', ...$arguments],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            null,
            ['JOB_MARKER' => $this->marker, 'JOB_SECONDS' => (string) $jobSeconds] + getenv(),
        );
        self::assertIsResource($worker);
        $this->worker = $worker;

        return (int) proc_get_status($worker)['pid'];
    }

    private function exitCode(): ?int
    {
        $code = null;
        $this->waitUntil(function () use (&$code): bool {
            $status = proc_get_status($this->worker);
            $code = $status['running'] ? null : ( $status['signaled'] ? -$status['termsig'] : $status['exitcode'] );

            return !$status['running'];
        });

        return $code;
    }

    private function waitUntil(callable $done, float $seconds = 10.0): bool
    {
        $deadline = microtime(true) + $seconds;
        while (microtime(true) < $deadline) {
            if ($done()) {
                return true;
            }
            usleep(50_000);
        }

        return false;
    }
}
