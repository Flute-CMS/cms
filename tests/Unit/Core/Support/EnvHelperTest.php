<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Tests\Support\FluteTestCase;

final class EnvHelperTest extends FluteTestCase
{
    public function test_env_reads_the_process_environment_once_vendor_is_loaded(): void
    {
        $code =
            'require "app/Helpers/Env.php"; require "vendor/autoload.php";'
            . ' echo json_encode([env("FLUTE_ENV_PROBE"), env("FLUTE_ENV_MISSING", "fallback"), env("FLUTE_ENV_FLAG")]);';
        $process = proc_open(
            [PHP_BINARY, '-r', $code],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            self::projectPath(),
            ['FLUTE_ENV_PROBE' => 'value', 'FLUTE_ENV_FLAG' => 'true', 'PATH' => (string) getenv('PATH')],
        );
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        proc_close($process);

        self::assertSame('["value","fallback",true]', $output);
    }

    public function test_every_bootstrap_loads_env_before_vendor(): void
    {
        foreach (['bootstrap/app.php', 'bootstrap/dev-reload-gate.php', 'tests/Bootstrap.php'] as $file) {
            $source = (string) file_get_contents(self::projectPath($file));
            $env = strpos($source, "app/Helpers/Env.php'");
            $vendor = strpos($source, "vendor/autoload.php';\n");

            self::assertNotFalse($env, $file);
            self::assertLessThan($vendor, $env, $file);
        }
    }
}
