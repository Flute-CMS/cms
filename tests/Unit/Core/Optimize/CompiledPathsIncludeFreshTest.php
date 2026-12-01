<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Optimize;

use Flute\Tests\Support\FluteTestCase;

final class CompiledPathsIncludeFreshTest extends FluteTestCase
{
    public function test_the_young_file_seam_holds_against_real_opcache_with_timestamps_off(): void
    {
        $this->runWorker('0');
    }

    public function test_the_young_file_seam_holds_against_real_opcache_with_timestamps_on(): void
    {
        $this->runWorker('1');
    }

    private function runWorker(string $validateTimestamps): void
    {
        function_exists('opcache_is_script_cached')
            || self::fail('the opcache extension is required for this behavior test');

        $worker = self::projectPath('tests/Unit/Core/Optimize/fixtures/include_fresh_worker.php');
        $proc = proc_open(
            [
                PHP_BINARY,
                '-d',
                'opcache.enable_cli=1',
                '-d',
                'opcache.validate_timestamps=' . $validateTimestamps,
                '-d',
                'opcache.file_update_protection=2',
                $worker,
                self::projectPath(),
            ],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );

        self::assertIsResource($proc, 'the worker did not start');

        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        $code = proc_close($proc);

        self::assertSame(0, $code, "worker failed:\n{$out}{$err}");
        self::assertSame('PASS', trim($out), "worker did not pass:\n{$out}{$err}");
    }
}
