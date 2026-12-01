<?php

declare(strict_types = 1);

namespace {
    if (!function_exists('html_attributes')) {
        function html_attributes(array $attributes): string
        {
            return '';
        }
    }
    if (!function_exists('csrf_field')) {
        function csrf_field(): string
        {
            return '';
        }
    }
    require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
}

namespace Flute\Tests\Unit\Core\UI {
    use Flute\Core\Template\Blade;
    use Flute\Core\Template\FluteBladeApplication as Container;
    use Flute\Core\UI\Providers\UIKitServiceProvider;
    use Flute\Tests\Support\FluteTestCase;
    use Illuminate\Container\Container as IlluminateContainer;
    use Illuminate\Contracts\View\Factory as FactoryContract;
    use Illuminate\Support\Facades\Facade;
    use Illuminate\View\Component;

    final class UIKitCatalogManifestTest extends FluteTestCase
    {
        private string $tmp;

        protected function setUp(): void
        {
            parent::setUp();
            $this->tmp = sys_get_temp_dir() . '/flute-catalog-' . bin2hex(random_bytes(6));
            @mkdir($this->tmp . '/views/layouts', 0o777, true);
            file_put_contents($this->tmp . '/views/layouts/app.blade.php', '@stack(\'styles\') @stack(\'content\')');
            file_put_contents($this->tmp . '/views/icon.blade.php', '<svg></svg>');
        }

        protected function tearDown(): void
        {
            Component::forgetFactory();
            Component::flushCache();
            Facade::clearResolvedInstances();
            IlluminateContainer::setInstance(null);
            $this->rrmdir($this->tmp);
            parent::tearDown();
        }

        public function test_catalog_renders_authoritative_manifest_and_every_upstream_probe(): void
        {
            $blade = $this->makeBlade();
            $manifest = UIKitServiceProvider::coreComponents();
            $upstream = UIKitServiceProvider::upstreamComponents();

            $html = $blade->render('ui::catalog', ['manifest' => $manifest, 'upstream' => $upstream]);

            foreach ($manifest as $alias => $view) {
                self::assertStringContainsString('data-catalog-component="' . $alias . '"', $html, $alias);
                self::assertStringContainsString('data-catalog-view="' . $view . '"', $html, $alias);
            }
            foreach ($upstream as $alias => $view) {
                self::assertStringContainsString('data-catalog-rendered-component="' . $alias . '"', $html, $alias);
            }
        }

        public function test_upstream_modules_map_to_exact_aliases_views_and_render_probes(): void
        {
            $expected = $this->expectedUpstreamComponents();

            // Upstream provenance is checked against the authored CSS: the vendor checkout is not in the repo.
            $components = dirname(__DIR__, 4) . '/app/Core/UI/Resources/assets/kit/css/components';
            foreach (array_keys($expected) as $module) {
                self::assertFileExists($components . '/' . $module . '.css', $module);
            }
            self::assertCount(82, $expected);
            self::assertSame(array_column($expected, 'view', 'alias'), UIKitServiceProvider::upstreamComponents());
            self::assertArrayHasKey('toast-region', UIKitServiceProvider::coreComponents());
            self::assertSame(UIKitServiceProvider::upstreamComponents(), array_intersect_key(
                UIKitServiceProvider::coreComponents(),
                UIKitServiceProvider::upstreamComponents(),
            ));
            $provider = (string) file_get_contents(
                dirname(__DIR__, 4) . '/app/Core/UI/Providers/UIKitServiceProvider.php',
            );
            $catalog = (string) file_get_contents(
                dirname(__DIR__, 4) . '/app/Core/UI/Resources/views/catalog.blade.php',
            );
            self::assertStringNotContainsString(
                'array_slice(self::coreComponents()',
                $provider,
                'upstream manifest must be explicit',
            );
            self::assertStringNotContainsString(
                'array_slice(',
                $catalog,
                'catalog probes must use the explicit upstream manifest',
            );

            $base = dirname(__DIR__, 4) . '/app/Core/UI/Resources/views/';
            foreach ($expected as $module => $component) {
                self::assertFileExists(
                    $base . str_replace('.', '/', substr($component['view'], 4)) . '.blade.php',
                    $module,
                );
            }

            $blade = $this->makeBlade();
            $html = $blade->render('ui::catalog', [
                'manifest' => UIKitServiceProvider::coreComponents(),
                'upstream' => UIKitServiceProvider::upstreamComponents(),
            ]);
            foreach ($expected as $module => $component) {
                self::assertStringContainsString(
                    'data-catalog-rendered-component="' . $component['alias'] . '"',
                    $html,
                    $module,
                );
            }
        }

        public function test_every_catalog_alias_has_a_core_view(): void
        {
            $base = dirname(__DIR__, 4) . '/app/Core/UI/Resources/views/';

            foreach (UIKitServiceProvider::coreComponents() as $alias => $view) {
                self::assertStringStartsWith('ui::', $view, $alias);
                self::assertFileExists($base . str_replace('.', '/', substr($view, 4)) . '.blade.php', $alias);
            }
        }

        public function test_catalog_route_requires_http_development_mode_not_debug_ip(): void
        {
            self::assertTrue(UIKitServiceProvider::shouldRegisterCatalog(false, true));
            self::assertFalse(
                UIKitServiceProvider::shouldRegisterCatalog(false, false),
                'debug IP cannot expose the production route',
            );
            self::assertFalse(
                UIKitServiceProvider::shouldRegisterCatalog(true, true),
                'CLI never registers the HTTP route',
            );
        }

        public function test_new_component_classes_have_authored_css_selectors(): void
        {
            // Selectors may live in the authored components or the patch sheets: search both.
            $assets = dirname(__DIR__, 4) . '/app/Core/UI/Resources/assets';
            $css = '';
            foreach (glob($assets . '/kit/css/{,components/}*.css', GLOB_BRACE) ?: [] as $sheet) {
                $css .= (string) file_get_contents($sheet);
            }
            foreach ([
                'autocomplete',
                'autocomplete__trigger',
                'autocomplete__popover',
                'autocomplete__filter',
                'combo-box',
                'combo-box__input-group',
                'combo-box__popover',
                'combo-box__trigger',
                'calendar',
                'calendar__header',
                'calendar__heading',
                'calendar__grid',
                'calendar__cell',
                'date-picker',
                'date-picker__trigger',
                'range-calendar',
                'range-calendar__header',
                'range-calendar__heading',
                'range-calendar__grid',
                'range-calendar__cell',
                'toggle-button',
                'toggle-button--sm',
                'toggle-button--lg',
                'ui-menu',
                'menu__popover',
                'menu-item',
            ] as $class) {
                self::assertMatchesRegularExpression(
                    '/\\.' . preg_quote($class, '/') . '(?![-_a-zA-Z0-9])/',
                    $css,
                    "Missing authored selector .{$class}",
                );
            }
        }

        /** @return array<string, array{alias: string, view: string}> */
        private function expectedUpstreamComponents(): array
        {
            $modules = [
                'close-button',
                'description',
                'error-message',
                'field-error',
                'label',
                'accordion',
                'breadcrumbs',
                'disclosure-group',
                'disclosure',
                'link',
                'pagination',
                'tabs',
                'button',
                'button-group',
                'toggle-button',
                'toggle-button-group',
                'toolbar',
                'dropdown',
                'list-box-item',
                'list-box-section',
                'list-box',
                'menu-item',
                'menu-section',
                'menu',
                'tag-group',
                'tag',
                'color-area',
                'color-picker',
                'color-slider',
                'color-swatch',
                'color-swatch-picker',
                'color-input-group',
                'color-field',
                'slider',
                'switch',
                'switch-group',
                'badge',
                'chip',
                'table',
                'alert',
                'empty-state',
                'skeleton',
                'meter',
                'progress-bar',
                'progress-circle',
                'spinner',
                'toast',
                'checkbox-group',
                'checkbox',
                'fieldset',
                'input-otp',
                'input',
                'input-group',
                'number-field',
                'radio-group',
                'radio',
                'textfield',
                'search-field',
                'textarea',
                'calendar',
                'range-calendar',
                'date-field',
                'time-field',
                'date-input-group',
                'date-picker',
                'date-range-picker',
                'card',
                'header',
                'separator',
                'surface',
                'avatar',
                'alert-dialog',
                'drawer',
                'modal',
                'popover',
                'tooltip',
                'combo-box',
                'select',
                'autocomplete',
                'kbd',
                'typography',
                'scroll-shadow',
            ];
            $aliases = [
                'list-box-item' => 'listbox.item',
                'list-box-section' => 'listbox.section',
                'list-box' => 'listbox',
                'menu-item' => 'menu.item',
                'menu-section' => 'menu.section',
            ];
            $views = [
                'button-group' => 'ui::components.forms.button-group',
                'switch' => 'ui::components.forms.toggle',
                'checkbox' => 'ui::components.forms.checkbox',
                'radio-group' => 'ui::components.forms.radio-group',
                'radio' => 'ui::components.forms.radio-group-item',
                'textarea' => 'ui::components.forms.textarea',
                'select' => 'ui::components.forms.select',
            ];

            $expected = [];
            foreach ($modules as $module) {
                $alias = $aliases[$module] ?? $module;
                $expected[$module] = ['alias' => $alias, 'view' => $views[$module] ?? 'ui::components.' . $alias];
            }

            return $expected;
        }

        private function makeBlade(): Blade
        {
            Component::forgetFactory();
            Component::flushCache();
            Facade::clearResolvedInstances();
            $container = new Container();
            IlluminateContainer::setInstance($container);
            $blade = new Blade([$this->tmp . '/views'], $this->tmp . '/cache', $container);
            $container->bind(FactoryContract::class, static fn() => $container->get('view'));
            $blade->addNamespace('flute', $this->tmp . '/views');
            $blade->addNamespace(
                UIKitServiceProvider::VIEW_NAMESPACE,
                dirname(__DIR__, 4) . '/app/Core/UI/Resources/views',
            );
            UIKitServiceProvider::registerCoreComponents($blade, UIKitServiceProvider::coreComponents());
            $blade->compiler()->component('icon', 'icon');

            return $blade;
        }

        private function rrmdir(string $dir): void
        {
            if (!is_dir($dir)) {
                return;
            }
            foreach (scandir($dir) ?: [] as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                $path = $dir . '/' . $item;
                is_dir($path) ? $this->rrmdir($path) : @unlink($path);
            }
            @rmdir($dir);
        }
    }
}
