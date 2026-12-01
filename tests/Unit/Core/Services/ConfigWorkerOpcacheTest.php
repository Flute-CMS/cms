<?php

declare(strict_types = 1);

namespace Flute\Core\Services\Concerns\ConfigurationService {
    // This process's opcache, kept by hand: the test runs without one, and another server process has its own.
    function opcache_invalidate(string $file, bool $force = false): bool
    {
        $GLOBALS['opcache_invalidated'][] = [$file, $force];
        unset($GLOBALS['opcache_cached'][$file]);

        return true;
    }

    function opcache_is_script_cached(string $file): bool
    {
        return isset($GLOBALS['opcache_cached'][$file]);
    }

    function opcache_compile_file(string $file): bool
    {
        $GLOBALS['opcache_cached'][$file] = true;

        return true;
    }
}

namespace Flute\Tests\Unit\Core\Services {
    use Flute\Core\Optimize\CompiledPaths;
    use Flute\Core\Services\ConfigurationService;
    use Flute\Tests\Support\FluteTestCase;
    use PHPUnit\Framework\Attributes\PreserveGlobalState;
    use PHPUnit\Framework\Attributes\RunInSeparateProcess;

    /** A console save does not reach the server's opcache: a booting worker must not read the config it held before. */
    final class ConfigWorkerOpcacheTest extends FluteTestCase
    {
        #[RunInSeparateProcess]
        #[PreserveGlobalState(false)]
        public function test_the_first_worker_on_a_new_generation_drops_the_config_code_and_the_next_ones_do_not(): void
        {
            $dir = sys_get_temp_dir() . '/flute-config-' . bin2hex(random_bytes(6));
            mkdir($dir);
            file_put_contents($dir . '/app.php', "<?php\nreturn ['name' => 'x'];\n");
            file_put_contents($dir . '/generation', 'g1');
            putenv('WORKER_GENERATION_FILE=' . $dir . '/generation');
            $GLOBALS['opcache_invalidated'] = [];
            $GLOBALS['opcache_cached'] = [];

            try {
                new ConfigurationService($dir);
                self::assertSame([], $GLOBALS['opcache_invalidated'], 'outside a worker every request reads the files');

                define('FLUTE_WORKER', true);
                new ConfigurationService($dir);
                $dropped = array_column($GLOBALS['opcache_invalidated'], 1, 0);
                self::assertTrue($dropped[$dir . '/app.php'] ?? false);
                self::assertTrue($dropped[BASE_PATH . 'config/app.php'] ?? false);
                if (is_file(CompiledPaths::config())) {
                    self::assertTrue($dropped[CompiledPaths::config()] ?? false);
                }

                $GLOBALS['opcache_invalidated'] = [];
                new ConfigurationService($dir);
                self::assertSame(
                    [],
                    $GLOBALS['opcache_invalidated'],
                    'this opcache already dropped them for this generation',
                );

                file_put_contents($dir . '/generation', 'g2');
                new ConfigurationService($dir);
                self::assertNotSame([], $GLOBALS['opcache_invalidated']);

                // Another server process on the same storage booted on g3 first and left the marker for it; this
                // one, with its own opcache, boots next.
                file_put_contents($dir . '/generation', 'g3');
                file_put_contents($dir . '/generation-opcache.php', "<?php return 'g3';\n");
                $GLOBALS['opcache_invalidated'] = [];
                $GLOBALS['opcache_cached'] = [];
                new ConfigurationService($dir);
                self::assertTrue(
                    array_column($GLOBALS['opcache_invalidated'], 1, 0)[$dir . '/app.php'] ?? false,
                    'a marker this opcache never cached does not prove it dropped the config',
                );
            } finally {
                array_map('unlink', glob($dir . '/*') ?: []);
                rmdir($dir);
            }
        }
    }
}
