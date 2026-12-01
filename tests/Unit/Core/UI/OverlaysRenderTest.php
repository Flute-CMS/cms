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

final class OverlaysRenderTest extends FluteTestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir() . '/flute-overlays-' . bin2hex(random_bytes(6));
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

    public static function overlayProvider(): array
    {
        return [
            'modal' => [
                '<x-modal id="account" inline><p>Content</p></x-modal>',
                [
                    '<dialog',
                    'id="account"',
                    'class="modal',
                    'modal__dialog--md',
                    'modal__body--scroll-inside',
                    'data-overlay="dialog"',
                    'data-modal-close',
                ],
            ],
            'alert dialog' => [
                '<x-alert-dialog id="confirm" title="Confirm">Body</x-alert-dialog>',
                ['<dialog', 'alert-dialog', 'alert-dialog__heading', 'alert-dialog__body', 'role="alertdialog"'],
            ],
            'alert dialog icon' => [
                '<x-alert-dialog id="confirm" title="Confirm" icon="!" icon-variant="danger">Body</x-alert-dialog>',
                ['alert-dialog__icon', 'alert-dialog__icon--danger'],
            ],
            'alert-dialog string icon is text' => [
                '<x-alert-dialog id="b" title="B" icon="a&b">Body</x-alert-dialog>',
                ['a&amp;b</span>'],
            ],
            'drawer' => [
                '<x-drawer id="side" placement="right">Body</x-drawer>',
                ['<dialog', 'drawer', 'data-placement="right"', 'drawer__dialog', 'drawer__backdrop--opaque'],
            ],
            'drawer sheet' => [
                '<x-drawer id="sheet" placement="bottom" backdrop="blur">Body</x-drawer>',
                ['drawer__content--bottom', 'drawer__handle', 'drawer-handle-bar', 'drawer__backdrop--blur'],
            ],
            'popover' => [
                '<x-popover id="help" trigger="Help">Body</x-popover>',
                [
                    'popover__trigger',
                    'aria-expanded="false"',
                    'class="popover"',
                    'data-overlay="popover"',
                    'data-slot="popover-overlay-arrow"',
                ],
            ],
            'tooltip' => [
                '<x-tooltip content="Help" placement="bottom">Trigger</x-tooltip>',
                ['tooltip__trigger', 'data-tooltip="Help"', 'data-tooltip-placement="bottom"'],
            ],
            'dropdown menu' => [
                '<x-dropdown id="account" label="Account"><a href="/profile">Profile</a></x-dropdown>',
                ['dropdown__trigger', 'aria-expanded="false"', 'role="menu"', 'class="dropdown__popover"'],
            ],
            'dropdown with a glyph trigger is named by its label' => [
                '<x-dropdown id="row" label="Row actions" icon="sl.linear.menu-dots" class="button--ghost"><a href="/x">X</a></x-dropdown>',
                ['button--icon-only button--ghost', 'aria-label="Row actions"', 'role="menu"'],
            ],
        ];
    }

    #[DataProvider('overlayProvider')]
    public function test_overlay_components_render_kit_markup(string $markup, array $needles): void
    {
        $blade = $this->makeBlade();
        file_put_contents($this->tmp . '/main/probe.blade.php', $markup);
        $html = trim($blade->render('probe'));

        foreach ($needles as $needle) {
            self::assertStringContainsString($needle, $html, "overlay output missing: {$needle}\n{$html}");
        }
    }

    public function test_alert_dialog_anatomy_nests_container_inside_backdrop(): void
    {
        // Container must nest inside the backdrop: a sibling backdrop would cover the dialog and eat clicks.
        foreach ([
            'probe-modal' => ['<x-modal id="account" inline><p>Content</p></x-modal>', 'modal'],
            'probe-alert' => ['<x-alert-dialog id="confirm" title="Confirm">Body</x-alert-dialog>', 'alert-dialog'],
        ] as $view => [$markup, $block]) {
            $blade = $this->makeBlade();
            file_put_contents($this->tmp . '/main/' . $view . '.blade.php', $markup);
            $html = preg_replace('/>\s+</', '><', trim($blade->render($view)));
            self::assertMatchesRegularExpression(
                '/<div class="'
                . $block
                . '__backdrop [^"]*" data-overlay-backdrop><div class="'
                . $block
                . '__container/',
                $html,
                "container must be nested inside the backdrop ({$view})\n{$html}",
            );
        }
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
