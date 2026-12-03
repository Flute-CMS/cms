<div class="footer-scripts">
    @stack('footer')

    @if (isset($sections['footer']))
        {!! $sections['footer'] !!}
    @endif
</div>

<script src="@asset('assets/js/libs/a11y-dialog.js')" defer @nonce></script>
<script src="@asset('assets/js/libs/floating.js')" defer @nonce></script>
<script src="@asset('assets/js/app/core.js')" defer @nonce></script>
<script src="@asset('assets/js/app/dom.js')" defer @nonce></script>
<script src="@asset('assets/js/app/profile-links.js')" defer @nonce></script>
<script src="@asset('assets/js/app/notifications.js')" defer @nonce></script>
@include('ui::partials.translation-scripts')
<script src="@asset('assets/js/app/connectivity.js')" defer @nonce></script>
<script src="@asset('assets/js/app.js')" defer @nonce></script>
<script @nonce>
    window.FlutePrefetchConfig = window.FlutePrefetchConfig || [];
    window.FlutePrefetchConfig.push({ ttl: {{ max(0, (int) config('view.prefetch_ttl', 30)) * 1000 }} });
</script>
@at('Core/Template/Resources/js/prefetch.js')
<script src="@asset('assets/js/libs/nprogress.js')" defer @nonce></script>

@include('flute::layouts.partials.asset-loader')

@bundle([
    tt('assets/scripts/third-party/simplebar.js'),
    tt('assets/scripts/third-party/tinycolor.js'),
    tt('assets/scripts/third-party/qrcode.js'),
    tt('assets/scripts/core/utils.js'),
    tt('assets/scripts/core/password-toggle.js'),
    tt('assets/scripts/core/filepond.js'),
], 'js')
<script @nonce>
    window.__imageCropperI18n = {
        crop_image: @json(__('def.crop_image')),
        rotate_left: @json(__('def.rotate_left')),
        rotate_right: @json(__('def.rotate_right')),
        flip_horizontal: @json(__('def.flip_horizontal')),
        flip_vertical: @json(__('def.flip_vertical')),
        zoom_in: @json(__('def.zoom_in')),
        zoom_out: @json(__('def.zoom_out')),
        reset: @json(__('def.reset')),
        cancel: @json(__('def.cancel')),
        apply: @json(__('def.apply')),
        free: @json(__('def.free')),
        square: @json(__('def.square')),
        landscape: @json(__('def.landscape')),
        portrait: @json(__('def.portrait'))
    };
</script>
@bundle([
    tt('assets/scripts/ui/image-cropper.js'),
    tt('assets/scripts/ui/file-upload-render.js'),
    tt('assets/scripts/ui/file-upload.js'),
    tt('assets/scripts/ui/bottom-sheet.js'),
    tt('assets/scripts/ui/user-card.js'),
    tt('assets/scripts/ui/profile-fx.js'),
    tt('assets/scripts/ui/profile-live.js'),
    tt('assets/scripts/ui/steps-kit.js'),
    tt('assets/scripts/ui/steps.js'),
    tt('assets/scripts/ui/translatable.js'),
    tt('assets/scripts/ui/otp-input.js'),
    tt('assets/scripts/ui/select.js'),
    tt('assets/scripts/ui/auth-modal.js'),
    tt('assets/scripts/ui/staff-peek.js'),
], 'js')

@include('flute::layouts.partials.runtime-scripts', ['bundle' => true, 'before' => [
    tt('assets/scripts/runtime/nav-active.js'),
    tt('assets/scripts/ui/sidebar-nav.js'),
    tt('assets/scripts/ui/tabbar.js'),
]])

@include('flute::partials.toasts')

@stack('scripts')

@if (isset($sections['scripts']))
    {!! $sections['scripts'] !!}
@endif

