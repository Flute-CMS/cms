<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Support\ModuleLayout;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class ModuleLayoutTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/module-layout-' . bin2hex(random_bytes(4));
        foreach ([
            'database/Entities',
            'Resources/config',
            'Resources/assets/scss',
            'Http/Controllers',
            'Submodules/Foo/Controllers',
            'Submodules/Bar',
        ] as $dir) {
            mkdir($this->root . '/' . $dir, 0o777, true);
        }
        touch($this->root . '/database/Entities/Thing.php');
        file_put_contents($this->root . '/Resources/config/example.php', '<?php return [];');
        touch($this->root . '/Resources/assets/scss/example.scss');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function test_snapshot_and_live_answers_agree(): void
    {
        $real = str_replace('\\', '/', (string) realpath($this->root));

        foreach ([$this->layout(self::scan($this->root)), $this->layout(null)] as $layout) {
            self::assertTrue($layout->exists());
            self::assertTrue($layout->hasDir('Http/Controllers'));
            self::assertFalse($layout->hasDir('Controllers'));
            self::assertTrue($layout->hasEntities());
            self::assertSame([['relative' => 'example.php', 'name' => 'example']], $layout->configs());
            self::assertSame(['Foo'], $layout->submodules());
            self::assertSame($real, $layout->realRoot());
            self::assertSame(
                $real . '/Resources/assets/scss/example.scss',
                $layout->sheet('Resources/assets/scss/example.scss'),
            );
            self::assertNull($layout->sheet('Resources/assets/scss/missing.scss'));
        }
    }

    public function test_snapshot_does_not_touch_the_disk_but_unknown_paths_are_probed(): void
    {
        $layout = $this->layout(self::scan($this->root));
        exec(
            'rm -rf ' . escapeshellarg($this->root . '/Http') . ' ' . escapeshellarg($this->root . '/Resources/assets'),
        );

        self::assertTrue($layout->hasDir('Http/Controllers'));
        self::assertNotNull($layout->sheet('Resources/assets/scss/example.scss'));

        self::assertFalse($layout->hasDir('Resources/extra'));
        mkdir($this->root . '/Resources/extra');
        self::assertTrue($layout->hasDir('Resources/extra'));
    }

    public function test_a_missing_module_has_nothing(): void
    {
        $missing = $this->root . '/gone';

        foreach ([$this->layout(self::scan($missing), $missing), $this->layout(null, $missing)] as $layout) {
            self::assertFalse($layout->exists());
            self::assertFalse($layout->hasDir('Http/Controllers'));
            self::assertFalse($layout->hasEntities());
            self::assertSame([], $layout->configs());
        }
    }

    /** @return array<string, mixed> */
    private static function scan(string $root): array
    {
        return ( new \ReflectionMethod(ModuleLayout::class, 'scan') )->invoke(null, $root);
    }

    /** @param ?array<string, mixed> $facts */
    private function layout(?array $facts, ?string $root = null): ModuleLayout
    {
        $class = new ReflectionClass(ModuleLayout::class);
        $layout = $class->newInstanceWithoutConstructor();
        $class->getConstructor()?->invoke($layout, $root ?? $this->root, $facts);

        return $layout;
    }
}
