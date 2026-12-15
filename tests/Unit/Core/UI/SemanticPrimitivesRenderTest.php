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

final class SemanticPrimitivesRenderTest extends FluteTestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir() . '/flute-semantic-' . bin2hex(random_bytes(6));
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

    public function test_semantic_shells_render_vendor_contracts(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-empty-state>Nothing here</x-empty-state>
            <x-header>Generic header</x-header>
            <x-surface variant="transparent">A</x-surface><x-surface variant="secondary">B</x-surface><x-surface variant="tertiary">C</x-surface><x-surface variant="invalid">D</x-surface>
            <x-kbd variant="light" abbr="Command">⌘</x-kbd>
            BLADE);

        foreach ([
            'class="empty-state"',
            'Nothing here',
            '<header class="header"',
            'Generic header',
            'surface--transparent',
            'surface--secondary',
            'surface--tertiary',
            'surface--default',
            '<kbd class="kbd kbd--light"',
            'kbd__content',
            'class="kbd__abbr" title="Command"',
        ] as $needle) {
            self::assertStringContainsString($needle, $html, $html);
        }
    }

    public function test_static_toast_and_region_render_accessible_slots(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-toast-region placement="bottom-end"><x-toast type="error" placement="bottom-end" title="Failed" message="Try again" action="Retry"><x-slot:indicator>!</x-slot:indicator><x-slot:close>X</x-slot:close></x-toast></x-toast-region>
            BLADE);

        foreach ([
            'toast-region toast-region--bottom-end',
            'data-toast-region="bottom-end"',
            'aria-live="polite"',
            'aria-atomic="false"',
            'toast toast--danger toast--bottom-end',
            'role="alert"',
            'toast__indicator',
            'toast__content',
            'toast__title',
            'toast__description',
            'toast__action',
            'type="button" class="toast__close-button" aria-label="' . __('def.close') . '"',
        ] as $needle) {
            self::assertStringContainsString($needle, $html, $html);
        }
    }

    public function test_native_table_data_empty_and_markup_contracts(): void
    {
        $data = $this->render(
            '<x-table caption="People" empty="None" :columns="[[\'label\' => \'Name\', \'field\' => \'name\'], [\'label\' => \'Bio\', \'field\' => \'bio\', \'raw\' => true]]" :rows="[[\'name\' => \'Ada\', \'bio\' => \'<b>Math</b>\']]" />',
        );
        foreach ([
            'class="table-root table-root--primary"',
            'class="table__scroll-container"',
            '<table class="table__content">',
            '<caption>People</caption>',
            'class="table__header"',
            'class="table__body"',
            'class="table__row"',
            'class="table__column"',
            'class="table__cell"',
            'Ada',
            '<b>Math</b>',
        ] as $needle) {
            self::assertStringContainsString($needle, $data, $data);
        }

        $empty = $this->render('<x-table empty="None" :columns="[[\'field\' => \'a\'], [\'field\' => \'b\']]" />');
        self::assertStringContainsString('colspan="2">None', $empty, $empty);

        $markup = $this->render(
            '<x-table><x-slot:head><thead data-head>Head</thead></x-slot:head><x-slot:body><tbody data-body>Body</tbody></x-slot:body><x-slot:foot><tfoot data-foot>Foot</tfoot></x-slot:foot></x-table>',
        );
        foreach ([
            '<thead data-head>Head</thead>',
            '<tbody data-body>Body</tbody>',
            '<tfoot data-foot>Foot</tfoot>',
        ] as $needle) {
            self::assertStringContainsString($needle, $markup, $markup);
        }
    }

    public function test_native_table_variant_footer_and_row_state_contracts(): void
    {
        $secondary = $this->render(
            '<x-table variant="secondary" :columns="[[\'field\' => \'a\', \'tree\' => true]]" :rows="[[\'a\' => \'One\', \'_selected\' => true, \'_level\' => 3], [\'a\' => \'Two\', \'_disabled\' => true]]">'
            . '<x-slot:footer>Total: 2</x-slot:footer><x-slot:loadMore>More</x-slot:loadMore></x-table>',
        );
        foreach ([
            'class="table-root table-root--secondary"',
            'data-selected="true"',
            'style="--table-row-level: 3"',
            'aria-disabled="true"',
            'data-tree-column',
            '<div class="table__footer">Total: 2</div>',
            'class="table__row table__load-more"',
            '<div class="table__load-more-content">More</div>',
        ] as $needle) {
            self::assertStringContainsString($needle, $secondary, $secondary);
        }
        // The footer is a sibling of <table> inside the root, not a <tfoot>.
        self::assertStringContainsString(
            '</table>',
            substr($secondary, 0, (int) strpos($secondary, 'table__footer')),
            $secondary,
        );

        // A resizable column swaps the scroll container for the vendor's resizable one.
        $resizable = $this->render(
            '<x-table resize-label="Resize" :columns="[[\'field\' => \'a\', \'resizable\' => true]]" :rows="[]" />',
        );
        self::assertStringContainsString('class="table__resizable-container"', $resizable, $resizable);
        self::assertStringContainsString('class="table__column-resizer"', $resizable, $resizable);
        self::assertStringNotContainsString('table__scroll-container', $resizable, $resizable);
    }

    public function test_bot_avatar_states_and_line(): void
    {
        $plain = $this->render('<x-bot-avatar state="thinking" class="x" />');
        self::assertStringContainsString('data-state="working"', $plain, $plain);
        self::assertStringContainsString('class="bot-avatar x"', $plain, $plain);
        self::assertStringNotContainsString('bot-say', $plain, $plain);
        $two = $this->render('<x-bot-avatar /><x-bot-avatar state="happy" />');
        self::assertSame(1, substr_count($two, 'id="flute-fx-libs"'), $two);
        // A bare Blade leaves @bundle uncompiled: one directive left = the scripts went out once.
        self::assertSame(1, substr_count($two, '@bundle('), $two);

        foreach (['happy', 'alert', 'error', 'sleeping'] as $state) {
            $html = $this->render('<x-bot-avatar state="' . $state . '" />');
            self::assertStringContainsString('data-state="' . $state . '"', $html, $html);
        }
        $unknown = $this->render('<x-bot-avatar state="dancing" />');
        self::assertStringContainsString('data-state="default"', $unknown, $unknown);

        $line = $this->render('<x-bot-avatar state="happy" class="x" label="Flute AI">All clear</x-bot-avatar>');
        foreach ([
            'class="bot-say x"',
            'class="bot-avatar"',
            'role="img" aria-label="Flute AI"',
            '<span class="bot-say__bubble">All clear</span>',
        ] as $needle) {
            self::assertStringContainsString($needle, $line, $line);
        }
    }

    private function render(string $markup): string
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
        foreach ([
            'empty-state',
            'header',
            'surface',
            'kbd',
            'toast',
            'toast-region',
            'table',
            'bot-avatar',
        ] as $alias) {
            $blade->compiler()->component('ui::components.' . $alias, $alias);
        }
        // The bare container has no icon module: a stub stands in for the toast glyph.
        file_put_contents($this->tmp . '/main/icon-stub.blade.php', '<i data-icon></i>');
        require_once dirname(__DIR__, 3) . '/Support/blade-helpers.php';
        $blade->compiler()->component('icon-stub', 'icon');
        file_put_contents($this->tmp . '/main/probe.blade.php', $markup);

        return $blade->render('probe');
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
