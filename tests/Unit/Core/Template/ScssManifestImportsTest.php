<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Template;

use Flute\Core\Template\Concerns\ScssManifest;
use PHPUnit\Framework\TestCase;

final class ScssManifestImportsTest extends TestCase
{
    public function test_an_absolute_import_is_a_dependency(): void
    {
        $dir = sys_get_temp_dir() . '/scss-abs-' . bin2hex(random_bytes(4));
        mkdir($dir . '/mod', 0o777, true);
        file_put_contents($dir . '/mod/_part.scss', 'a { b: c; }');
        file_put_contents($dir . '/mod/style.scss', '@import "part";');
        file_put_contents($dir . '/entry.scss', "@import '{$dir}/mod/style.scss';");

        $collector = new class {
            use ScssManifest;

            /** @return list<string> */
            public function collect(string $path): array
            {
                $visited = [];

                return $this->collectScssDependencies($path, $visited);
            }
        };

        try {
            $found = array_map(static fn(string $p): string => basename($p), $collector->collect($dir . '/entry.scss'));
            self::assertSame(['entry.scss', 'style.scss', '_part.scss'], $found);
        } finally {
            array_map('unlink', [$dir . '/mod/_part.scss', $dir . '/mod/style.scss', $dir . '/entry.scss']);
            rmdir($dir . '/mod');
            rmdir($dir);
        }
    }
}
