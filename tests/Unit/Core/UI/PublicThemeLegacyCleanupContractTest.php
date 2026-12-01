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

final class PublicThemeLegacyCleanupContractTest extends FluteTestCase
{
    private const THEME = 'app/Themes/standard/';

    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir() . '/flute-legacy-cleanup-' . bin2hex(random_bytes(6));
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

    public function test_confirmation_owner_keeps_dialog_ids_close_and_button_semantics(): void
    {
        $view = $this->source('views/partials/confirmation.blade.php');
        $owner = $this->source('assets/scripts/runtime/ui-state-confirm.js');

        foreach ([
            '<x-alert-dialog id="confirmation-dialog"',
            'confirmation-dialog-icon',
            'confirmation-dialog-message',
            'confirmation-dialog-cancel',
            'confirmation-dialog-confirm',
            'autofocus',
        ] as $hook) {
            self::assertStringContainsString($hook, $view);
        }
        self::assertSame(2, substr_count($view, '<x-button'));
        self::assertSame(2, substr_count($view, 'htmlType="button"'));
        self::assertStringContainsString('type="error"', $view);
        self::assertStringContainsString('type="outline-primary"', $view);
        self::assertStringNotContainsString('class="btn', $view);
        self::assertStringContainsString('closeModal("confirmation-dialog")', $owner);
        self::assertStringContainsString('openModal("confirmation-dialog")', $owner);
        // A kit dialog now: a dismissal without an answer is the dialog's own `close` event.
        self::assertStringNotContainsString('legacy-modal', $view . $owner);
        self::assertStringContainsString('dialogElement?.addEventListener(', $owner);

        $buttons = $this->renderButtons($view);
        self::assertCount(2, $buttons);
        $this->assertNoSubmitButtons($buttons);
        $this->assertButtonVariant($buttons, 'confirmation-dialog-cancel', 'button--outline');
        $this->assertButtonVariant($buttons, 'confirmation-dialog-confirm', 'button--danger');
    }

    public function test_cropper_owner_keeps_template_actions_range_and_close_contract(): void
    {
        $view = $this->source('views/partials/image-cropper.blade.php');
        $owner = $this->source('assets/scripts/ui/image-cropper.js');

        // Native <dialog> + Discord-style actions (zoom / rotate / reset / submit).
        foreach ([
            'image-cropper-template',
            'image-cropper-dialog',
            '<dialog',
            'data-crop-stage',
            'data-crop-action="zoom-out"',
            'data-crop-action="zoom-in"',
            'data-crop-action="rotate"',
            'data-crop-action="reset"',
            'data-crop-action="cancel"',
            'data-crop-action="apply"',
            'type="range"',
            'max="4"',
            'step="0.01"',
            'value="1"',
        ] as $hook) {
            self::assertStringContainsString($hook, $view);
        }
        self::assertStringContainsString('getElementById("image-cropper-template")', $owner);
        self::assertStringContainsString('closest("[data-crop-action]")', $owner);
        self::assertStringContainsString('showModal', $owner);
        self::assertStringContainsString('document.body.appendChild', $owner);
        self::assertStringContainsString('rotate90', $owner);
    }

    public function test_tiptap_owner_keeps_template_ids_fields_actions_and_button_semantics(): void
    {
        $view = $this->source('views/components/richtext-icons.blade.php');
        $owner = $this->source('assets/scripts/richtext/modals.js');

        foreach ([
            'richtext-editor-icons',
            'tiptap-modal-link-tpl',
            'tiptap-modal-table-tpl',
            'tiptap-modal-youtube-tpl',
            'tiptap-modal-image-alt-tpl',
            'data-field="url"',
            'data-field="title"',
            '<x-checkbox name="blank"',
            'data-field="alt"',
            'data-modal-action="unlink"',
            'data-modal-action="cancel"',
            'data-modal-action="apply"',
            'data-modal-action="insert"',
            'data-modal-action="save"',
            '<x-modal id="tiptap-modal-link"',
        ] as $hook) {
            self::assertStringContainsString($hook, $view);
        }
        self::assertSame(7, substr_count($view, '<x-button'));
        self::assertSame(7, substr_count($view, 'htmlType="button"'));
        self::assertStringNotContainsString('class="btn', $view);
        // Kit dialogs opened through the overlay kit (centred on desktop, a bottom sheet on phones).
        self::assertStringNotContainsString('legacy-modal', $view . $owner);
        self::assertStringContainsString("clone.querySelector('dialog')", $owner);
        self::assertStringContainsString('kit.open(dialog.id)', $owner);
        self::assertStringContainsString('urlInput && urlInput.focus()', $owner);
        self::assertStringContainsString('editor.chain().focus()', $owner);

        $buttons = $this->renderButtons($view);
        self::assertCount(7, $buttons);
        $this->assertNoSubmitButtons($buttons);
        $this->assertButtonVariant($buttons, 'data-modal-action="unlink"', 'button--danger');
        $this->assertButtonVariant($buttons, 'data-modal-action="cancel"', 'button--outline');
        $this->assertButtonVariant($buttons, 'data-modal-action="apply"', 'button--primary');
        $this->assertButtonVariant($buttons, 'data-modal-action="insert"', 'button--primary');
        $this->assertButtonVariant($buttons, 'data-modal-action="save"', 'button--primary');
    }

    public function test_editor_widget_uses_kit_card_without_changing_hx_contract(): void
    {
        $view = $this->source('views/widgets/editor.blade.php');
        $owner = (string) file_get_contents(self::projectPath('app/Core/Modules/Page/Widgets/EditorWidget.php'));

        self::assertStringContainsString('<x-card class="content-editor md-content"', $view);
        self::assertStringContainsString('bodyClass="card-body"', $view);
        foreach ([
            'hx-boost="true"',
            'hx-target="#main"',
            'hx-swap="outerHTML transition:true"',
            '{!! $html !!}',
        ] as $hook) {
            self::assertStringContainsString($hook, $view);
        }
        self::assertStringContainsString("return view('flute::widgets.editor'", $owner);
        self::assertStringContainsString("'inCard' => \$settings['inCard'] ?? false", $owner);
    }

    private function source(string $relative): string
    {
        $source = file_get_contents(self::projectPath(self::THEME . $relative));
        self::assertIsString($source, $relative);

        return $source;
    }

    /**
     * @return array<int, array{tag: string, html: string}>
     */
    private function renderButtons(string $source): array
    {
        preg_match_all('/<x-button\b[^>]*>/s', $source, $matches);

        $buttons = [];
        foreach ($matches[0] as $tag) {
            $buttons[] = ['tag' => $tag, 'html' => trim($this->render($tag . 'OK</x-button>'))];
        }

        return $buttons;
    }

    /** @param array<int, array{tag: string, html: string}> $buttons */
    private function assertNoSubmitButtons(array $buttons): void
    {
        foreach ($buttons as $button) {
            self::assertStringStartsWith('<button', $button['html'], $button['tag']);
            self::assertStringContainsString('type="button"', $button['html'], $button['tag']);
            self::assertStringNotContainsString('type="submit"', $button['html'], $button['tag']);
        }
    }

    /** @param array<int, array{tag: string, html: string}> $buttons */
    private function assertButtonVariant(array $buttons, string $marker, string $variantClass): void
    {
        $found = false;
        foreach ($buttons as $button) {
            if (str_contains($button['tag'], $marker)) {
                $found = true;
                self::assertStringContainsString($variantClass, $button['html'], $marker . ' => ' . $button['html']);
            }
        }
        self::assertTrue($found, 'button marker not found: ' . $marker);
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

        $blade->addNamespace(UIKitServiceProvider::VIEW_NAMESPACE, self::projectPath('app/Core/UI/Resources/views'));
        UIKitServiceProvider::registerCoreComponents($blade, UIKitServiceProvider::coreComponents());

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
