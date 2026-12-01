<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Template;

use Flute\Core\Template\Blade;
use Flute\Core\Template\CachingViewFinder;
use Flute\Core\Template\FluteBladeApplication;
use Flute\Core\Template\Template;
use Flute\Tests\Support\FluteTestCase;
use Illuminate\Container\Container;
use Illuminate\Filesystem\Filesystem;

/** A theme overrides a module's view by shipping the same relative path under `views/modules/<namespace>/`. */
final class ModuleViewOverrideTest extends FluteTestCase
{
    private string $root;

    private Container $container;

    protected function setUp(): void
    {
        parent::setUp();
        $this->container = Container::getInstance();
        $this->root = sys_get_temp_dir() . '/flute-module-views-' . bin2hex(random_bytes(4));

        $this->put('views/page.blade.php', "@include('shop::part')|<x-shop::card />|@include('shop::only-module')");
        $this->put('module/part.blade.php', 'module-part');
        $this->put('module/only-module.blade.php', 'module-only');
        $this->put('module/components/card.blade.php', 'module-card');
        $this->put('app/Themes/child/views/modules/shop/part.blade.php', 'child-part');
        $this->put('app/Themes/parent/views/modules/shop/part.blade.php', 'parent-part');
        $this->put('app/Themes/parent/views/modules/shop/components/card.blade.php', 'parent-card');

        foreach (['flute', 'sections', 'admin', 'admin-shop', 'studio', 'studio-kit'] as $reserved) {
            $this->put("app/Themes/child/views/modules/{$reserved}/part.blade.php", 'never');
        }

        mkdir($this->root . '/cache', 0o775, true);
        mkdir($this->root . '/app/Themes/standard/views', 0o775, true);
    }

    protected function tearDown(): void
    {
        Container::setInstance($this->container);
        exec('rm -rf ' . escapeshellarg($this->root));
        parent::tearDown();
    }

    public function test_the_hierarchy_is_child_first_and_engine_namespaces_are_skipped(): void
    {
        self::assertSame(
            [
                'shop' => [
                    $this->root . '/app/Themes/child/views/modules/shop',
                    $this->root . '/app/Themes/parent/views/modules/shop',
                ],
            ],
            Template::moduleViewOverrides(['child', 'parent', 'standard'], $this->root . '/app'),
        );
    }

    public function test_a_theme_without_overrides_registers_nothing(): void
    {
        self::assertSame([], Template::moduleViewOverrides(['standard', 'missing'], $this->root . '/app'));
    }

    public function test_the_theme_wins_for_includes_and_components_when_the_module_registered_first(): void
    {
        $blade = $this->blade();
        $blade->addNamespace('shop', $this->root . '/module');
        $this->override($blade);

        self::assertSame('child-part|parent-card|module-only', trim($blade->render('page')));
    }

    public function test_the_theme_wins_when_the_module_registers_after_it(): void
    {
        $blade = $this->blade();
        $this->override($blade);
        $blade->addNamespace('shop', $this->root . '/module');

        self::assertSame('child-part|parent-card|module-only', trim($blade->render('page')));
    }

    public function test_without_the_override_the_module_renders_its_own_views(): void
    {
        $blade = $this->blade();
        $blade->addNamespace('shop', $this->root . '/module');

        self::assertSame('module-part|module-card|module-only', trim($blade->render('page')));
    }

    public function test_the_caching_finder_resolves_the_theme_file_in_either_order(): void
    {
        $dirs = Template::moduleViewOverrides(['child', 'parent', 'standard'], $this->root . '/app')['shop'];

        $moduleFirst = new CachingViewFinder(new Filesystem(), [$this->root . '/views']);
        $moduleFirst->addNamespace('shop', $this->root . '/module');
        $moduleFirst->prependNamespace('shop', $dirs);

        $themeFirst = new CachingViewFinder(new Filesystem(), [$this->root . '/views']);
        $themeFirst->prependNamespace('shop', $dirs);
        $themeFirst->addNamespace('shop', $this->root . '/module');

        foreach ([$moduleFirst, $themeFirst] as $finder) {
            self::assertSame($dirs[0] . '/part.blade.php', $finder->find('shop::part'));
            self::assertSame($dirs[1] . '/components/card.blade.php', $finder->find('shop::components.card'));
            self::assertSame($this->root . '/module/only-module.blade.php', $finder->find('shop::only-module'));
        }
    }

    private function blade(): Blade
    {
        // `<x-*>` tags resolve the view factory through the global container: wired as Template::setupBlade does.
        $container = new FluteBladeApplication();
        $container->bind(\Illuminate\Contracts\Foundation\Application::class, FluteBladeApplication::class);
        $container->alias('view', \Illuminate\Contracts\View\Factory::class);
        Container::setInstance($container);

        return new Blade($this->root . '/views', $this->root . '/cache', $container);
    }

    private function override(Blade $blade): void
    {
        foreach (Template::moduleViewOverrides(['child', 'parent', 'standard'], $this->root . '/app') as $ns => $dirs) {
            $blade->__call('prependNamespace', [$ns, $dirs]);
        }
    }

    private function put(string $path, string $content): void
    {
        @mkdir(dirname($this->root . '/' . $path), 0o775, true);
        file_put_contents($this->root . '/' . $path, $content);
    }
}
