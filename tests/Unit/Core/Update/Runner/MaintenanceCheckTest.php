<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update\Runner;

use Flute\Tests\Support\FluteTestCase;

final class MaintenanceCheckTest extends FluteTestCase
{
    private const JOURNAL = 'storage/app/update/journal.json';

    private string $base;

    protected function setUp(): void
    {
        if (!function_exists('proc_open')) {
            self::markTestSkipped('proc_open is not available.');
        }

        $this->base = sys_get_temp_dir() . '/flute-maintenance-' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->base . 'public', 0o775, true);
        mkdir($this->base . 'storage/app/update/runner-lab', 0o775, true);
        copy(self::projectPath('public/maintenance-check.php'), $this->base . 'public/maintenance-check.php');
        copy(
            self::projectPath('bootstrap/update-runner.php'),
            $this->base . 'storage/app/update/runner-lab/update-runner.php',
        );
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->base));
    }

    public function test_a_poll_during_the_update_waits_and_drives_a_step(): void
    {
        $before = $this->journal('rollback', 'migrations');

        self::assertSame(503, $this->answer());
        self::assertNotSame($before, file_get_contents($this->base . self::JOURNAL));
    }

    public function test_a_poll_while_a_step_runs_elsewhere_only_waits(): void
    {
        $before = $this->journal('rollback', 'migrations');
        $lock = fopen($this->base . 'storage/app/update/journal.lock', 'c');
        self::assertIsResource($lock);
        flock($lock, LOCK_EX);

        self::assertSame(503, $this->answer());
        self::assertSame($before, file_get_contents($this->base . self::JOURNAL));
    }

    public function test_a_stuck_update_keeps_the_page_waiting(): void
    {
        $before = $this->journal('stuck', 'dirs');

        self::assertSame(503, $this->answer());
        self::assertSame($before, file_get_contents($this->base . self::JOURNAL));
    }

    public function test_the_page_reloads_once_the_update_ends(): void
    {
        $this->journal('done', null);

        self::assertSame(204, $this->answer());
    }

    private function journal(string $phase, ?string $step): string
    {
        $body = (string) json_encode([
            'format' => 1,
            'id' => 'lab',
            'mode' => 'update',
            'phase' => $phase,
            'step' => $step,
            'started_at' => time(),
            'heartbeat_at' => time(),
            'paths' => ['runner' => 'runner-lab'],
            'migrations_applied' => [],
        ]);
        file_put_contents($this->base . self::JOURNAL, $body);

        return $body;
    }

    private function answer(): int
    {
        $prepend = $this->base . 'prepend.php';
        file_put_contents(
            $prepend,
            '<?php register_shutdown_function(static function () { fwrite(STDERR, (string) http_response_code()); });',
        );
        $process = proc_open(
            [\PHP_BINARY, '-d', 'auto_prepend_file=' . $prepend, $this->base . 'public/maintenance-check.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        stream_get_contents($pipes[1]);
        $code = (string) stream_get_contents($pipes[2]);
        proc_close($process);

        return (int) substr($code, -3);
    }
}
