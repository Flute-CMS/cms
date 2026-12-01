<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Template;

use Flute\Core\Template\Template;
use Flute\Core\Template\TemplateCompiler;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;

final class TemplateCompilerTest extends TestCase
{
    public function test_a_view_compiled_under_another_component_table_gets_another_file(): void
    {
        $compiler = self::compiler();
        $compiler->component('ui::components.button', 'button');
        $site = $compiler->getCompiledPath('/app/views/page.blade.php');

        foreach ([
            static fn() => $compiler->component('admin::components.button', 'button'),
            static fn() => $compiler->componentNamespace('App\\Components', 'app'),
        ] as $change) {
            $before = $compiler->getCompiledPath('/app/views/page.blade.php');
            $change();
            self::assertNotSame($before, $compiler->getCompiledPath('/app/views/page.blade.php'));
        }

        self::assertNotSame($site, $compiler->getCompiledPath('/app/views/page.blade.php'));
        self::assertStringStartsWith(sys_get_temp_dir() . '/', $site);
    }

    public function test_the_same_table_registered_in_another_order_shares_the_file(): void
    {
        $one = self::compiler();
        $one->component('a', 'a');
        $one->component('b', 'b');
        $two = self::compiler();
        $two->component('b', 'b');
        $two->component('a', 'a');

        self::assertSame($one->getCompiledPath('/v.blade.php'), $two->getCompiledPath('/v.blade.php'));
        self::assertNotSame($one->getCompiledPath('/v.blade.php'), $one->getCompiledPath('/w.blade.php'));
    }

    public function test_the_boot_table_comes_back_whole(): void
    {
        $compiler = self::compiler();
        $compiler->component('ui::components.button', 'button');
        $compiler->rememberBootTable();
        $boot = $compiler->getCompiledPath('/v.blade.php');

        $compiler->component('admin::components.button', 'button');
        $compiler->component('admin::components.help-tip', 'help-tip');
        $compiler->restoreBootTable();

        self::assertSame(['button' => 'ui::components.button'], $compiler->getClassComponentAliases());
        self::assertSame($boot, $compiler->getCompiledPath('/v.blade.php'));
    }

    public function test_the_public_table_leaves_out_the_admins_and_goes_with_the_request(): void
    {
        $compiler = self::compiler();
        $compiler->component('ui::components.button', 'button');
        $compiler->rememberBootTable();
        $compiler->component('ui::components.card', 'early-card');

        $compiler->rememberPublicTable();
        $compiler->component('admin::components.button', 'button');
        $compiler->component('admin::components.help-tip', 'help-tip');
        $compiler->rememberAdminTable();
        $compiler->component('ui::components.card', 'late-card');
        $compiler->componentNamespace('Example\\Components', 'example');

        [$aliases, $namespaces] = $compiler->publicTable();
        ksort($aliases);
        self::assertSame(
            [
                'button' => 'ui::components.button',
                'early-card' => 'ui::components.card',
                'late-card' => 'ui::components.card',
            ],
            $aliases,
        );
        self::assertSame(['example' => 'Example\\Components'], $namespaces);

        $compiler->restoreBootTable();
        $compiler->component('ui::components.card', 'other-card');

        self::assertSame($compiler->table(), $compiler->publicTable());
    }

    public function test_a_class_component_does_not_take_the_attributes_of_the_component_around_it(): void
    {
        $php = TemplateCompiler::compileClassComponentOpening('Icon', "'icon'", "['path' => 'sl.linear.home']", 'h');

        self::assertStringContainsString("Icon::resolve(['path' => 'sl.linear.home']);", $php);
        self::assertStringNotContainsString('$attributes->all()', $php);
    }

    public function test_a_draft_themes_files_are_kept_apart(): void
    {
        $compiler = self::compiler();
        $site = $compiler->getCompiledPath('/v.blade.php');
        $compiler->compileApart();

        self::assertSame(
            dirname($site) . '/' . TemplateCompiler::PREVIEWS . '/' . basename($site),
            $compiler->getCompiledPath('/v.blade.php'),
        );
    }

    public function test_warm_view_compiles_without_executing_and_rebuilds_after_a_source_edit(): void
    {
        $directory = sys_get_temp_dir() . '/flute-view-warm-' . bin2hex(random_bytes(8));
        $source = $directory . '/example.blade.php';
        $files = new Filesystem();
        $compiler = new TemplateCompiler($files, $directory);
        $compiled = $compiler->getCompiledPath($source);
        mkdir($directory);

        try {
            file_put_contents($source, '@php throw new RuntimeException("view was executed"); @endphp');
            touch($source, time() - 5);
            self::assertTrue($compiler->warmView($source));
            self::assertFileExists($compiled);
            self::assertFalse($compiler->warmView($source));

            file_put_contents($source, 'updated');
            touch($source, time() + 5);
            clearstatcache();
            self::assertTrue($compiler->warmView($source));
            self::expectOutputString('updated');
            include $compiled;
        } finally {
            $files->deleteDirectory($directory);
        }
    }

    public function test_a_modules_admin_view_is_told_from_its_site_view(): void
    {
        self::assertTrue(Template::isAdminView(BASE_PATH . 'app/Modules/Example/Resources/views/admin/now.blade.php'));
        self::assertTrue(Template::isAdminView(BASE_PATH . 'app/Modules/Example/Admin/Resources/views/a.blade.php'));
        self::assertFalse(Template::isAdminView(BASE_PATH . 'app/Modules/Example/Resources/views/page.blade.php'));
    }

    private static function compiler(): TemplateCompiler
    {
        return new TemplateCompiler(new Filesystem(), sys_get_temp_dir());
    }
}
