<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\UI;

use Flute\Core\Template\Blade;
use Flute\Core\Template\FluteBladeApplication as Container;
use Flute\Core\UI\Providers\UIKitServiceProvider;
use Flute\Tests\Support\FluteTestCase;
use Illuminate\Container\Container as IlluminateContainer;
use Illuminate\Contracts\View\Factory as FactoryContract;
use Illuminate\Support\Facades\Facade;
use Illuminate\View\Component;

/**
 * A theme alias claimed first must beat the core alias: the core registration skips claimed aliases.
 */
final class UIKitComponentPrecedenceTest extends FluteTestCase
{
    private string $tmp;

    /** @var array<string,string> alias => view (the fixture the provider would register) */
    private array $coreAliases;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmp = sys_get_temp_dir() . '/flute-uikit-' . bin2hex(random_bytes(6));
        $this->mkfile('core/components/kit-fixture.blade.php', 'CORE-FIXTURE');
        $this->mkfile('theme/override/kit-fixture.blade.php', 'THEME-FIXTURE');
        $this->mkfile('main/probe.blade.php', '<x-kit-fixture />');

        // `ui::components.kit-fixture` — same shape as the real coreComponents() entries.
        $this->coreAliases = ['kit-fixture' => 'ui::components.kit-fixture'];
    }

    protected function tearDown(): void
    {
        // Don't leak our bare container / factory statics into the rest of the suite.
        Component::forgetFactory();
        Component::flushCache();
        Facade::clearResolvedInstances();
        IlluminateContainer::setInstance(null);

        $this->rrmdir($this->tmp);
        parent::tearDown();
    }

    public function test_core_alias_renders_core_view_when_theme_has_no_override(): void
    {
        $blade = $this->makeBlade();

        UIKitServiceProvider::registerCoreComponents($blade, $this->coreAliases);

        self::assertSame('CORE-FIXTURE', trim($blade->render('probe')));
    }

    public function test_theme_file_beats_core_alias(): void
    {
        $blade = $this->makeBlade();

        // Simulate the theme's discoverComponents() claiming the alias first.
        $blade->compiler()->component('override.kit-fixture', 'kit-fixture');

        UIKitServiceProvider::registerCoreComponents($blade, $this->coreAliases);

        self::assertArrayHasKey('kit-fixture', $blade->compiler()->getClassComponentAliases());
        self::assertSame(
            'override.kit-fixture',
            $blade->compiler()->getClassComponentAliases()['kit-fixture'],
            'core registration must not overwrite a theme-claimed alias',
        );
        self::assertSame('THEME-FIXTURE', trim($blade->render('probe')));
    }

    private function makeBlade(): Blade
    {
        // Illuminate\View keeps process-global statics that leak between cases: reset them per Blade.
        Component::forgetFactory();
        Component::flushCache();
        Facade::clearResolvedInstances();

        $container = new Container();
        IlluminateContainer::setInstance($container);

        // Unique cache dir per instance: same view name, different resolved component.
        $blade = new Blade(
            [$this->tmp . '/main', $this->tmp . '/theme'],
            $this->tmp . '/cache-' . bin2hex(random_bytes(4)),
            $container,
        );
        $container->bind(FactoryContract::class, static fn() => $container->get('view'));

        $blade->addNamespace(UIKitServiceProvider::VIEW_NAMESPACE, $this->tmp . '/core');

        return $blade;
    }

    private function mkfile(string $relative, string $contents): void
    {
        $full = $this->tmp . '/' . $relative;
        @mkdir(dirname($full), 0o777, true);
        file_put_contents($full, $contents);
    }

    private function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $items = scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->rrmdir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
