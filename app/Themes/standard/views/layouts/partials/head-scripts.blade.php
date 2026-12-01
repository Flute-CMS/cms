@include('flute::partials.colors')

<script @nonce>
    window.u = window.u || function(path) {
        var base = @json((string) url('/'));
        if (!path) return base;
        path = String(path);
        if (/^(?:[a-z][a-z0-9+.-]*:)?\/\//i.test(path) || path.charAt(0) === '#') {
            return path;
        }
        return base.replace(/\/+$/, '') + '/' + path.replace(/^\/+/, '');
    };
</script>
@at('Core/Template/Resources/js/flute-bridge.js')
@at('Core/Template/Resources/js/flute-actions.js')

{{-- flute-ui.js in <head hx-head="append"> so it survives htmx-boost (body-end drops FluteUI after first boost). --}}
@include('ui::partials.flute-ui-scripts', ['bundle' => true])
@at('Core/Template/Resources/js/scoped-styles.js')
{{-- In <head> for the same reason; it only acts once the signed-in body carries its prompt. --}}
@at('Core/Modules/Admin/UI/Resources/assets/admin-elevation.js')

<script type="module" @nonce>import * as F from "@at('Core/UI/Resources/assets/third-party/floating-ui.js', true)";window.FloatingUIDOM=F;</script>
{{-- The kit as a few deferred bundles in its load order: thirty module requests held back the page's fonts and images. --}}
@at('Core/UI/Resources/assets/kit/state.js')
@include('ui::partials.overlay-scripts', ['bundle' => true])
@include('ui::partials.kit-scripts', ['bundle' => true, 'names' => ['sheet', 'menu', 'toast', 'odometer', 'notice', 'tabs', 'optimistic']])
@include('ui::partials.controls-scripts', ['bundle' => true])
@include('ui::partials.color-scripts', ['bundle' => true])
@include('ui::partials.choice-scripts', ['bundle' => true])
@include('ui::partials.lightbox')
@include('ui::partials.editor')

@include('flute::partials.theme-color')
