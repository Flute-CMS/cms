<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Exception;
use Flute\Core\Services\FileSystemService;
use Flute\Tests\Support\FluteTestCase;

final class FileSystemServiceTest extends FluteTestCase
{
    public function test_update_config_writes_requireable_php_array(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'flute-config-');
        self::assertIsString($file);

        $service = new FileSystemService();
        $service->updateConfig($file, [
            'database' => [
                'host' => 'localhost',
                'port' => 3306,
                'flags' => [
                    'ssl' => false,
                    'strict' => true,
                ],
            ],
        ]);

        $loaded = require $file;
        self::assertSame(
            [
                'database' => [
                    'host' => 'localhost',
                    'port' => 3306,
                    'flags' => [
                        'ssl' => false,
                        'strict' => true,
                    ],
                ],
            ],
            $loaded,
        );
    }

    public function test_update_config_fails_before_writing_when_target_file_is_missing(): void
    {
        $service = new FileSystemService();
        $missing = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'flute-missing-' . bin2hex(random_bytes(4)) . '.php';

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Configuration file');

        $service->updateConfig($missing, ['app' => ['debug' => true]]);
    }

    public function test_compiled_helpers_keep_string_literals_and_hoist_imports(): void
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'flute-helpers-' . bin2hex(random_bytes(4));
        mkdir($dir);
        $source = $dir . DIRECTORY_SEPARATOR . 'Probe.php';
        file_put_contents($source, <<<'PHP'
            <?php

            use Flute\Core\Services\FileSystemService;

            // a comment that goes
            if (!function_exists('zz_compiled_helper_probe')) {
                /** and a docblock */
                function zz_compiled_helper_probe(): string
                {
                    $tail = "' />";
                    $join = static function (string $a) use ($tail): string {
                        return $a . $tail;
                    };

                    return $join('http://x.test/* kept */ // kept' . ' a - b = c ' . FileSystemService::class);
                }
            }
            PHP);
        $compiled = $dir . DIRECTORY_SEPARATOR . 'compiled.php';
        file_put_contents($compiled, FileSystemService::compileHelpers([$source]));

        require $compiled;

        self::assertSame(
            "http://x.test/* kept */ // kept a - b = c Flute\\Core\\Services\\FileSystemService' />",
            call_user_func('zz_compiled_helper_probe'),
        );
        self::assertSame(1, substr_count(
            (string) file_get_contents($compiled),
            'use Flute\\Core\\Services\\FileSystemService;',
        ));
        self::assertStringNotContainsString('comment', (string) file_get_contents($compiled));

        unlink($source);
        unlink($compiled);
        rmdir($dir);
    }
}
