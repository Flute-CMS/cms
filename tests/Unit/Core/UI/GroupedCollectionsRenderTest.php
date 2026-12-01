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
use PHPUnit\Framework\Attributes\DataProvider;

final class GroupedCollectionsRenderTest extends FluteTestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir() . '/flute-grouped-collections-' . bin2hex(random_bytes(6));
        @mkdir($this->tmp . '/main', 0o777, true);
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

    public static function componentProvider(): array
    {
        return [
            'toggle group' => [
                '<x-toggle-button-group name="view" selection-mode="multiple" orientation="vertical" detached required><x-toggle-button value="grid" selected>Grid</x-toggle-button><x-toggle-button value="list">List</x-toggle-button></x-toggle-button-group>',
                [
                    'class="toggle-button-group toggle-button-group--vertical toggle-button-group--detached"',
                    'data-ui-toggle-group',
                    'data-selection-mode="multiple"',
                    'data-required="true"',
                    'data-toggle-group-value',
                    'class="toggle-button toggle-button--md toggle-button--default"',
                    // Vendor CSS rounds edges via :first-child/:last-child: buttons stay direct children, the value carrier trails.
                    '<span class="toggle-button-group__separator" aria-hidden="true"></span>',
                    '</button><button type="button" class="toggle-button',
                    'List</button></div><span data-toggle-group-values hidden></span>',
                ],
            ],
            'button group' => [
                '<x-button-group orientation="vertical" full-width><x-button type="secondary">One</x-button><x-button type="secondary"><span class="button-group__separator" aria-hidden="true"></span>Two</x-button></x-button-group>',
                [
                    'class="button-group button-group--vertical button-group--full-width"',
                    'role="group"',
                    'class="button button--secondary"',
                    'class="button-group__separator"',
                ],
            ],
            'checkbox group' => [
                '<x-checkbox-group name="topics" label="Topics" description="Choose one" error="Required" required disabled><x-fields.checkbox name="topics[]" value="news" label="News" /></x-checkbox-group>',
                [
                    'class="checkbox-group checkbox-group--primary"',
                    '<fieldset',
                    'disabled',
                    'data-required="true"',
                    'checkbox-group__items',
                    'data-slot="checkbox"',
                    'class="checkbox checkbox--primary"',
                    'data-slot="description"',
                    'data-slot="error-message"',
                ],
            ],
            // Upstream ships no `.checkbox-group--secondary` CSS: the skin only lands on each `.checkbox--secondary`.
            'checkbox group secondary' => [
                '<x-checkbox-group name="topics" variant="secondary"><x-fields.checkbox name="topics[]" value="news" label="News" variant="secondary" /></x-checkbox-group>',
                [
                    'class="checkbox-group checkbox-group--secondary"',
                    'class="checkbox checkbox--secondary"',
                ],
            ],
            'switch group' => [
                '<x-switch-group label="Alerts" orientation="horizontal" disabled><x-fields.toggle name="mail" label="Mail" /></x-switch-group>',
                ['class="switch-group switch-group--horizontal"', '<fieldset', 'disabled', 'switch-group__items'],
            ],
            'disclosure group' => [
                '<x-disclosure-group><x-disclosure label="Native details" open>Body</x-disclosure><x-disclosure label="Disabled" disabled>Locked</x-disclosure></x-disclosure-group>',
                [
                    'class="disclosure-group"',
                    '<details',
                    'class="disclosure"',
                    'class="disclosure__trigger"',
                    'class="disclosure__indicator" data-expanded="true"',
                    'aria-disabled="true"',
                    'data-disabled="true"',
                    'data-expanded="true"',
                    'class="disclosure__content" data-expanded="true"',
                    'class="disclosure__body" data-expanded="true"',
                ],
            ],
            'listbox section' => [
                '<x-listbox label="Actions"><x-listbox.section label="Editing"><x-listbox.item value="edit">Edit</x-listbox.item></x-listbox.section></x-listbox>',
                [
                    'class="list-box-section"',
                    'role="group"',
                    'aria-label="Editing"',
                    'class="list-box-item list-box-item--default"',
                ],
            ],
            'menu hierarchy' => [
                '<x-menu label="Actions" name="action"><x-menu.section label="Editing"><x-menu.item value="edit" description="Edit item" selection-mode="single">Edit</x-menu.item><x-menu.item value="delete" disabled>Delete</x-menu.item></x-menu.section><span data-legacy-slot>Legacy</span></x-menu>',
                [
                    'class="ui-menu"',
                    'class="menu__popover popover"',
                    'class="menu"',
                    'class="menu-section"',
                    'class="menu-item menu-item--default"',
                    'data-slot="label"',
                    'data-slot="description"',
                    'data-disabled="true"',
                    'data-menu-value',
                    'data-legacy-slot',
                    'data-slot="menu-item-indicator--checkmark"',
                ],
            ],
            'menu item indicators' => [
                '<x-menu label="View"><x-menu.item value="compact" indicator="dot" selection-mode="single" selected>Compact</x-menu.item><x-menu.item value="share" submenu>Share</x-menu.item></x-menu>',
                [
                    'data-selection-mode="single"',
                    'data-slot="menu-item-indicator--dot"',
                    'data-has-submenu="true"',
                    'aria-haspopup="menu"',
                    'class="menu-item__indicator menu-item__indicator--submenu"',
                    'data-slot="submenu-indicator"',
                ],
            ],
            'tag group' => [
                '<x-tag-group name="labels" label="Labels" description="Pick labels" selection-mode="multiple" required><x-tag value="php" selected removable>PHP</x-tag></x-tag-group>',
                [
                    'class="tag-group"',
                    'class="tag-group__list"',
                    'role="group"',
                    'aria-labelledby="tag-group-label-',
                    'class="tag tag--md tag--default"',
                    'data-selected="true"',
                    'class="tag__remove-button"',
                    'data-tag-group-value',
                    'data-slot="description"',
                ],
            ],
        ];
    }

    #[DataProvider('componentProvider')]
    public function test_grouped_component_markup(string $markup, array $needles): void
    {
        $blade = $this->makeBlade();
        file_put_contents($this->tmp . '/main/probe.blade.php', $markup);
        $html = $blade->render('probe');

        foreach ($needles as $needle) {
            self::assertStringContainsString($needle, $html, $html);
        }
    }

    public function test_legacy_menu_slot_is_nested_without_rewriting(): void
    {
        $blade = $this->makeBlade();
        file_put_contents(
            $this->tmp . '/main/probe.blade.php',
            '<x-menu><a class="legacy-action" href="/legacy">Legacy action</a></x-menu>',
        );
        $html = $blade->render('probe');

        self::assertMatchesRegularExpression('/class="menu"[^>]*>.*class="legacy-action"/s', $html);
        self::assertStringNotContainsString('class="menu legacy-action"', $html);
    }

    private function makeBlade(): Blade
    {
        Component::forgetFactory();
        Component::flushCache();
        Facade::clearResolvedInstances();
        $container = new Container();
        IlluminateContainer::setInstance($container);
        $blade = new Blade([$this->tmp . '/main'], $this->tmp . '/cache-' . bin2hex(random_bytes(4)), $container);
        $container->bind(FactoryContract::class, static fn() => $container->get('view'));
        $blade->addNamespace(
            UIKitServiceProvider::VIEW_NAMESPACE,
            dirname(__DIR__, 4) . '/app/Core/UI/Resources/views',
        );
        UIKitServiceProvider::registerCoreComponents($blade, UIKitServiceProvider::coreComponents());
        // Stub `<x-icon>` so icon-using collections (tag remove button) render standalone.
        file_put_contents($this->tmp . '/main/icon-stub.blade.php', '<svg data-icon-stub {{ $attributes }}></svg>');
        require_once dirname(__DIR__, 3) . '/Support/blade-helpers.php';
        $blade->compiler()->component('icon-stub', 'icon');
        foreach ([
            'toggle-button-group',
            'checkbox-group',
            'switch-group',
            'disclosure',
            'disclosure-group',
            'tag',
            'tag-group',
        ] as $alias) {
            $blade->compiler()->component("ui::components.{$alias}", $alias);
        }
        $blade->compiler()->component('ui::components.listbox.section', 'listbox.section');
        $blade->compiler()->component('ui::components.menu.item', 'menu.item');
        $blade->compiler()->component('ui::components.menu.section', 'menu.section');

        return $blade;
    }

    private function rrmdir(string $dir): void
    {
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
