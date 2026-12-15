<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Optimize;

use Flute\Core\Optimize\ConfigCompiler;
use PHPUnit\Framework\TestCase;

final class ConfigCompilerTest extends TestCase
{
    public function test_compile_writes_config_artifact_with_temp_config_tree(): void
    {
        $root = sys_get_temp_dir() . '/flute-config-compiler-' . bin2hex(random_bytes(6));
        $configDir = $root . '/config';
        mkdir($configDir, 0o775, true);

        file_put_contents($configDir . '/app.php', "<?php\n\nreturn ['name' => 'Test', 'debug' => false];\n");
        file_put_contents($configDir . '/cache.php', "<?php\n\nreturn ['driver' => 'array'];\n");

        $compiler = new ConfigCompiler($root . '/');
        $compiled = $compiler->compile();

        self::assertSame('Test', $compiled['app']['name'] ?? null);
        self::assertFileExists($root . '/storage/app/compiled/config.php');

        // The environment is read where it is used: a cache or database setting is never frozen by optimize.
        $artifact = require $root . '/storage/app/compiled/config.php';
        self::assertArrayNotHasKey('cache', $artifact);
        self::assertSame(['cache' => ['driver' => 'array']], ConfigCompiler::loadInfrastructure($root . '/'));

        @unlink($root . '/storage/app/compiled/config.php');
        @rmdir($root . '/storage/app/compiled');
        @rmdir($root . '/storage/app');
        @rmdir($root . '/storage');
        @unlink($configDir . '/app.php');
        @unlink($configDir . '/cache.php');
        @rmdir($configDir);
        @rmdir($root);
    }

    public function test_debug_follows_the_base_file_not_the_overlay_or_the_address_list(): void
    {
        $root = sys_get_temp_dir() . '/flute-config-compiler-' . bin2hex(random_bytes(6));
        mkdir($root . '/config', 0o775, true);
        mkdir($root . '/config-dev', 0o775, true);

        file_put_contents(
            $root . '/config/app.php',
            "<?php\n\nreturn ['debug' => false, 'debug_ips' => ['1.2.3.4']];\n",
        );
        file_put_contents(
            $root . '/config-dev/app.php',
            "<?php\n\nreturn ['debug' => true, 'development_mode' => true];\n",
        );
        self::assertFalse(( new ConfigCompiler($root . '/') )->compile()['app']['debug']);

        file_put_contents($root . '/config/app.php', "<?php\n\nreturn ['debug' => true];\n");
        $app = ( new ConfigCompiler($root . '/') )->compile()['app'];
        self::assertTrue($app['debug']);
        self::assertFalse($app['development_mode']);

        foreach (['storage/app/compiled/config.php', 'config/app.php', 'config-dev/app.php'] as $file) {
            @unlink($root . '/' . $file);
        }
        foreach (['storage/app/compiled', 'storage/app', 'storage', 'config', 'config-dev', ''] as $dir) {
            @rmdir($root . '/' . $dir);
        }
    }
}
