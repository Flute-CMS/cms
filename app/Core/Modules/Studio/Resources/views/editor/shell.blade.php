<!DOCTYPE html>
<html lang="{{ strtolower(app()->getLang()) }}" data-flute-ui data-theme="light" class="studio">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ $boot['csrf'] }}">
    <title>{{ __('studio-editor.title', ['page' => $boot['page']['name'] ?? '']) }}</title>
    {{-- The chrome follows the OS, never the site's Appearance: that one belongs to the canvas. --}}
    <script @nonce>
        document.documentElement.setAttribute('data-theme', matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
        // The shell has no @view-transition: a cross-document transition into it is aborted, and Chrome reports the
        // rejected promises as uncaught errors. Registered in <head>, before the first render that fires pagereveal.
        addEventListener('pagereveal', function (e) {
            var vt = e.viewTransition;
            if (!vt) return;
            var quiet = function () {};
            vt.ready.catch(quiet);
            vt.finished.catch(quiet);
            vt.updateCallbackDone.catch(quiet);
        });
    </script>
    @at('Core/Modules/Admin/UI/Resources/css/admin-ui-tokens.css')
    {{-- Catalogue faces, so font options and theme cards show each font; a file downloads only once something uses it. --}}
    <style>{!! app(\Flute\Core\Modules\Studio\Fonts\FontCatalog::class)->css() !!}</style>
    @include('ui::partials.kit-styles', ['only' => [
        'base.css', '_animate.css', 'close-button.css', 'label.css', 'description.css', 'field-error.css', 'button.css', 'toggle-button.css',
        'toggle-button-group.css', 'input-group.css', 'input.css', 'textfield.css', 'textarea.css', 'select.css',
        'switch.css', 'tabs.css', 'menu.css', 'menu-item.css', 'popover.css', 'modal.css', 'toast.css', 'kbd.css', 'separator.css', 'forms.css',
        'list-box.css', 'list-box-item.css', 'list-box-section.css', 'color-area.css', 'color-field.css', 'color-input-group.css', 'color-picker.css', 'color-slider.css',
        'color-swatch.css', 'slider.css', 'number-field.css', 'search-field.css', 'tooltip.css', 'dropdown.css', 'disclosure.css', 'chip.css',
        'empty-state.css', 'checkbox.css', 'choice.css', 'color.css', 'overlay.css', 'fx.css',
    ]])
    @bundle([
        'Core/Modules/Studio/Resources/assets/editor/studio-tokens.css',
        'Core/Modules/Studio/Resources/assets/editor/studio-layout.css',
        'Core/Modules/Studio/Resources/assets/editor/studio-motion.css',
        'Core/Modules/Studio/Resources/assets/editor/studio-controls.css',
        'Core/Modules/Studio/Resources/assets/editor/studio-panel.css',
        'Core/Modules/Studio/Resources/assets/editor/studio-structure.css',
        'Core/Modules/Studio/Resources/assets/editor/studio-inspector.css',
        'Core/Modules/Studio/Resources/assets/editor/studio-code.css',
        'Core/Modules/Studio/Resources/assets/editor/studio-palette.css',
        'Core/Modules/Studio/Resources/assets/editor/studio-style.css',
        'Core/Modules/Studio/Resources/assets/editor/studio-style-presets.css',
        'Core/Modules/Studio/Resources/assets/editor/studio-pages.css',
        'Core/Modules/Studio/Resources/assets/editor/studio-publish.css',
        'Core/Modules/Studio/Resources/assets/editor/studio-markup.css',
        'Core/Modules/Studio/Resources/assets/editor/studio-island.css',
        'Core/Modules/Studio/Resources/assets/editor/studio-island-card.css',
        'Core/Modules/Studio/Resources/assets/editor/studio-hints.css',
    ], 'css')
</head>
<body class="studio__body" data-studio-mode="manual">
    <script type="application/json" data-studio-boot>{!! json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
    @include('studio::editor.topbar')
    @include('studio::editor.panel')
    <main class="studio-stage" data-studio-stage data-device="{{ $boot['devices'][0] }}">
        <iframe class="studio-stage__frame" data-studio-frame src="{{ $canvas }}" title="{{ __('studio-editor.canvas.title') }}"></iframe>
    </main>
    @include('studio::editor.palette')
    @include('studio::editor.dialogs')
    @include('studio::editor.icons')
    @include('studio::editor.controls')
    @include('studio::editor.hints')
    <p class="studio-live" data-studio-live role="status" aria-live="polite"></p>
    @if ($boot['can']['activate'])
        {{-- Sudo for the owner's theme switch and for undoing files an assistant run wrote; the prompt takes the editor's dialog look. --}}
        <div hidden data-flute-elevation-i18n data-class="modal__dialog modal__dialog--sm studio-dialog studio-sudo"
            data-title="{{ __('auth.reauth.title') }}"
            data-description-password="{{ __('auth.reauth.description_password') }}"
            data-description-2fa="{{ __('auth.reauth.description_2fa') }}"
            data-description-none="{{ __('auth.reauth.description_none') }}"
            data-instruction-password="{{ __('auth.reauth.instruction_password') }}"
            data-instruction-2fa="{{ __('auth.reauth.instruction_2fa') }}"
            data-password-label="{{ __('auth.reauth.password_label') }}"
            data-code-label="{{ __('auth.reauth.code_label') }}"
            data-submit="{{ __('auth.reauth.submit') }}"
            data-cancel="{{ __('auth.reauth.cancel') }}"></div>
        @at('Core/Modules/Admin/UI/Resources/assets/admin-elevation.js')
    @endif
    @include('ui::partials.media-library')
    @include('ui::partials.icon-picker')
    {{-- Floating-UI anchors the kit's listbox / colour popover / tooltip (kit state.js FlutePosition). --}}
    <script type="module" @nonce>import * as F from "@at('Core/UI/Resources/assets/third-party/floating-ui.js', true)";window.FloatingUIDOM=F;</script>
    @at('Core/UI/Resources/assets/kit/state.js')
    @include('ui::partials.controls-scripts', ['module' => false])
    @include('ui::partials.toast-scripts', ['bundle' => true])
    @include('ui::partials.overlay-scripts')
    @include('ui::partials.choice-scripts', ['bundle' => true])
    @include('ui::partials.color-scripts', ['module' => false])
    @include('ui::partials.menu-scripts', ['bundle' => true])
    @include('ui::partials.fx-scripts', ['bundle' => true])
    @bundle([
        'Core/Modules/Studio/Resources/assets/editor/studio-boot.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-motion.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-controls.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-controls-choice.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-dialog.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-island-view.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-island.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-wire.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-bridge.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-store.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-sync.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-history.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-stage.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-ops.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-fields.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-fields-picked.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-fields-rows.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-fields-repeater.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-fields-link.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-fields-rich.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-shell-fields.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-code-editor.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-code-draft.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-code-editor-cm.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-structure-site.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-structure-keys.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-foreign-inserts.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-foreign-texts.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-foreign.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-structure.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-structure-drag.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-inspector-menu.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-inspector.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-look.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-code-parts.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-code.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-layer-code.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-skeleton-code.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-scripts-code.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-palette-find.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-palette-own.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-palette-view.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-palette-preview.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-palette.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-style.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-style-scheme.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-style-presets.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-style-contrast.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-style-typed.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-style-colors.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-style-frame.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-markup.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-pages-menu.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-pages.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-pages-create.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-pages-missing.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-pages-starters.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-pages-delete.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-page-settings.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-versions.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-publish-view.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-publish.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-topbar.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-drop.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-inline.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-translate.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-hints.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-hints-demo.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-hints-view.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-hints-catalog.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-hints-help.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-hints-steps.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-hints-start.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-keys.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-canvas-swap.js',
        'Core/Modules/Studio/Resources/assets/editor/studio-app.js',
    ], 'js')
    @if ($boot['ai'] !== null)
        @include(\Flute\Core\Modules\Studio\Http\StudioBoot::assistant()->view())
    @endif
</body>
</html>
