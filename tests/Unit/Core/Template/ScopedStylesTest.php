<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Template;

use Flute\Core\Template\ScopedStyles;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class ScopedStylesTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/scoped-styles-' . bin2hex(random_bytes(4));
        foreach (['First/Resources/views', 'Second/Resources/views', 'Theme/views'] as $sub) {
            mkdir($this->dir . '/' . $sub, 0o777, true);
        }
        // register() takes resolved paths, as ModuleLayout hands them over.
        $this->dir = (string) realpath($this->dir);
        touch($this->dir . '/First/a.scss');
        touch($this->dir . '/Second/b.scss');
        $this->reset();
    }

    protected function tearDown(): void
    {
        $this->reset();
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function test_a_view_marks_its_scope_by_path_or_namespace(): void
    {
        ScopedStyles::register($this->dir . '/First', $this->dir . '/First/a.scss');
        ScopedStyles::register($this->dir . '/Second', $this->dir . '/Second/b.scss');
        ScopedStyles::alias('second', $this->dir . '/Second');

        ScopedStyles::seen('flute::layouts.app', $this->dir . '/Theme/views/app.blade.php');
        self::assertSame([], $this->used());

        ScopedStyles::seen('first::page', realpath($this->dir) . '/First/Resources/views/page.blade.php');
        // A theme's copy of a module view still belongs to the module.
        ScopedStyles::seen('second::card', $this->dir . '/Theme/views/second/card.blade.php');

        self::assertCount(2, $this->used());

        // A kit family is named by its views, wherever their files live.
        ScopedStyles::registerViews('kit:x', ['ui::components.x'], [$this->dir . '/First/a.scss']);
        ScopedStyles::seen('ui::components.x', $this->dir . '/Theme/views/x.blade.php');
        self::assertArrayHasKey('kit:x', $this->used());
    }

    public function test_only_registered_files_compile_as_scoped(): void
    {
        ScopedStyles::register($this->dir . '/First', $this->dir . '/First/a.scss');
        ScopedStyles::register($this->dir . '/First', $this->dir . '/First/a.scss');

        self::assertTrue(ScopedStyles::isScoped($this->dir . '/First/a.scss'));
        self::assertFalse(ScopedStyles::isScoped($this->dir . '/Second/b.scss'));
        self::assertSame('<link rel="stylesheet" href="/a.css?v=1&amp;x" data-scoped-style="ab cd">', ( new \ReflectionMethod(
            ScopedStyles::class,
            'link',
        ) )->invoke(null, '/a.css?v=1&x', 'ab cd'));
    }

    /** @return array<string, true> */
    private function used(): array
    {
        return ( new ReflectionClass(ScopedStyles::class) )->getStaticPropertyValue('used');
    }

    private function reset(): void
    {
        $class = new ReflectionClass(ScopedStyles::class);
        foreach (['sheets', 'namespaces', 'views', 'used'] as $property) {
            $class->setStaticPropertyValue($property, []);
        }
    }
}
