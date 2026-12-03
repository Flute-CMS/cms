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

final class NavigationRenderTest extends FluteTestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir() . '/flute-navigation-' . bin2hex(random_bytes(6));
        @mkdir($this->tmp . '/main', 0o777, true);
        file_put_contents($this->tmp . '/main/icon-stub.blade.php', '<svg data-icon-stub {{ $attributes }}></svg>');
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

    public static function navigationProvider(): array
    {
        return [
            'tabs and aliases' => [
                '<x-tabs name="settings" variant="segment" hx-push-url="true" scroll-prev-label="Previous" scroll-next-label="Next"><x-slot name="headings"><x-tab-heading name="general" active>General</x-tab-heading><x-tab-heading name="security" url="/settings/security" :reloadable="false">Security</x-tab-heading></x-slot><x-tab-body><x-tab-content name="general" active>One</x-tab-content><x-tab-content name="security">Two</x-tab-content></x-tab-body></x-tabs>',
                [
                    'class="tabs tabs--segment"',
                    'data-tabs-variant="segment"',
                    'data-orientation="horizontal"',
                    'role="tablist"',
                    'class="tabs__tab" data-tab-heading="general"',
                    'aria-selected="true" data-selected="true"',
                    'data-reloadable="false"',
                    'class="tabs__panel"',
                    'class="tabs__list-container__scroller scroll-shadow scroll-shadow--horizontal scroll-shadow--fade scroll-shadow--hide-scrollbar" data-orientation="horizontal"',
                    'class="tabs__list-container__scroll-prev" data-tabs-scroll="prev"',
                    'class="tabs__list-container__scroll-next" data-tabs-scroll="next"',
                ],
            ],
            'tabs vertical orientation reaches every vendor layer' => [
                '<x-tabs name="side" variant="underline" orientation="vertical" scroll-prev-label="Up" scroll-next-label="Down"><x-slot name="headings"><x-tab-heading name="general" active>General</x-tab-heading></x-slot><x-tab-body><x-tab-content name="general" active>One</x-tab-content></x-tab-body></x-tabs>',
                [
                    'class="tabs tabs--secondary"',
                    'data-tabs-id="tab__side" data-orientation="vertical"',
                    'class="tabs__list-container__scroller scroll-shadow scroll-shadow--vertical scroll-shadow--fade scroll-shadow--hide-scrollbar" data-orientation="vertical"',
                    'class="tabs__list" role="tablist" aria-label="side" data-orientation="vertical"',
                    // @aware carries orientation through x-tab-body down to the panel
                    'class="tabs__panel" role="tabpanel" aria-labelledby="tab-general" tabindex="0" data-orientation="vertical"',
                ],
            ],
            'tabs without scrolling drop the scroll-shadow and the chevrons' => [
                '<x-tabs name="plain" :scrollable="false"><x-slot name="headings"><x-tab-heading name="general" active>General</x-tab-heading></x-slot></x-tabs>',
                ['class="tabs__list-container__scroller" data-orientation="horizontal"'],
            ],
            'accordion' => [
                '<x-accordion :items="[[\'heading\' => \'Question\', \'content\' => \'Answer\', \'open\' => true]]" />',
                ['class="accordion"', '<details', 'class="accordion__trigger"', 'open'],
            ],
            'breadcrumbs' => [
                '<x-breadcrumbs :items="[[\'title\' => \'Home\', \'url\' => \'/\'], [\'title\' => \'Here\']]" />',
                [
                    '<ol class="breadcrumbs">',
                    'aria-label="Breadcrumb"',
                    'data-current="true" aria-current="page"',
                    'data-icon-stub',
                ],
            ],
            'pagination' => [
                '<x-pagination :page="3" :total-pages="8" href="/items?page=:page" previous-label="Previous" next-label="Next" />',
                [
                    'class="pagination"',
                    'class="pagination__item"',
                    'data-active="true" aria-current="page"',
                    'href="/items?page=2"',
                    'pagination__ellipsis',
                    'aria-label="Previous"',
                    'aria-label="Next"',
                ],
            ],
            'pagination disabled controls' => [
                '<x-pagination :page="1" :total-pages="2" href="/items?page=:page" previous-label="Previous" next-label="Next" />',
                ['type="button" class="pagination__link pagination__link--nav" aria-label="Previous" disabled'],
            ],
            'pagination without href is inert' => [
                '<x-pagination :page="3" :total-pages="8" previous-label="Previous" next-label="Next" />',
                ['<span class="pagination__link">1</span>', '<span class="pagination__link">8</span>'],
            ],
            'table' => [
                '<x-table :columns="[[\'label\' => \'Name\', \'field\' => \'name\']]" :rows="[[\'name\' => \'Ada\']]" />',
                ['class="table-root table-root--primary"', 'class="table__column"', 'Ada'],
            ],
            'table slot' => [
                '<x-table><thead><tr><th>Custom</th></tr></thead><tbody><tr><td>Slot row</td></tr></tbody></x-table>',
                ['class="table__content"', '<th>Custom</th>', '<td>Slot row</td>'],
            ],
            'table named slots' => [
                '<x-table><x-slot:head><thead><tr><th>Named</th></tr></thead></x-slot:head><x-slot:body><tbody><tr><td>Named row</td></tr></tbody></x-slot:body></x-table>',
                ['class="table__content"', '<th>Named</th>', '<td>Named row</td>'],
            ],
            'listbox and toolbar' => [
                '<x-listbox label="Actions"><x-listbox.item value="edit" description="Edit item" selected>Edit</x-listbox.item><x-listbox.item value="delete" variant="danger" disabled>Delete</x-listbox.item></x-listbox><x-toolbar><button>Save</button></x-toolbar>',
                [
                    'class="list-box"',
                    'class="list-box-item list-box-item--default"',
                    'class="list-box-item list-box-item--danger"',
                    '<span data-slot="description">Edit item</span>',
                    'role="listbox"',
                    'aria-selected="true" data-selected="true"',
                    'tabindex="0"',
                    'aria-disabled="true" data-disabled="true"',
                    'class="toolbar"',
                ],
            ],
        ];
    }

    #[DataProvider('navigationProvider')]
    public function test_navigation_component_renders(string $markup, array $needles): void
    {
        $blade = $this->makeBlade();
        file_put_contents($this->tmp . '/main/probe.blade.php', $markup);
        $html = $blade->render('probe');
        foreach ($needles as $needle) {
            self::assertStringContainsString($needle, $html, $html);
        }
    }

    public function test_non_scrollable_tabs_omit_the_overflow_chevrons(): void
    {
        $blade = $this->makeBlade();
        file_put_contents(
            $this->tmp . '/main/probe.blade.php',
            '<x-tabs name="plain" :scrollable="false"><x-slot name="headings"><x-tab-heading name="general" active>General</x-tab-heading></x-slot></x-tabs>',
        );
        $html = $blade->render('probe');
        self::assertStringNotContainsString('data-tabs-scroll', $html);
        self::assertStringNotContainsString('scroll-shadow', $html);
    }

    public function test_a_tab_label_prints_text_escaped_once(): void
    {
        $blade = $this->makeBlade();
        file_put_contents(
            $this->tmp . '/main/probe.blade.php',
            '<x-tab-heading name="a" :label="\'<b>x</b>\'" /><x-tab-heading name="b" :label="e(\'Tom & Jerry\')" /><x-tab-heading name="c"><b>slot</b></x-tab-heading>',
        );
        $html = $blade->render('probe');
        self::assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $html);
        self::assertStringContainsString('Tom &amp; Jerry', $html);
        self::assertStringNotContainsString('&amp;amp;', $html);
        self::assertStringContainsString('<b>slot</b>', $html);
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
        require_once dirname(__DIR__, 3) . '/Support/blade-helpers.php';
        $blade->compiler()->component('icon-stub', 'icon');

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
