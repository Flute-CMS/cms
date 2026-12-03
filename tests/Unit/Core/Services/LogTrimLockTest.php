<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Services\LoggerService;
use Flute\Tests\Support\FluteTestCase;

final class LogTrimLockTest extends FluteTestCase
{
    public function test_a_line_written_while_the_log_is_trimmed_survives(): void
    {
        $file = sys_get_temp_dir() . '/flute-trim-' . bin2hex(random_bytes(6)) . '.log';
        file_put_contents($file, str_repeat("[2026-10-17 00:00:00] app.INFO: filler line\n", 2000));
        $ready = $file . '.locked';

        $writer = proc_open([PHP_BINARY, '-r', '
            $h = fopen($argv[1], "ab");
            flock($h, LOCK_EX);
            touch($argv[2]);
            usleep(500000);
            fwrite($h, "[2026-10-17 00:00:01] app.INFO: late line\n");
            fflush($h);
            flock($h, LOCK_UN);
        ', $file, $ready], [], $pipes);

        try {
            $deadline = microtime(true) + 5;
            while (!is_file($ready) && microtime(true) < $deadline) {
                usleep(10000);
            }

            $logger = ( new \ReflectionClass(LoggerService::class) )->newInstanceWithoutConstructor();
            ( new \ReflectionMethod($logger, 'trimOversized') )->invoke($logger, $file, 20_000);
            proc_close($writer);

            $kept = (string) file_get_contents($file);
            self::assertStringContainsString('trimmed by logs:cleanup', $kept);
            self::assertStringEndsWith("late line\n", $kept);
        } finally {
            @unlink($file);
            @unlink($ready);
        }
    }
}
