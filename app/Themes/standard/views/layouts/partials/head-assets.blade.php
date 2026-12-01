@if (!$isPartialRequest)
    @at(tt('assets/sass/app.scss'))
@endif
{{-- Stylesheets of the modules this page renders, right after the master (ScopedStyles). --}}
{!! \Flute\Core\Template\ScopedStyles::MARKER !!}

@include('flute::partials.background')
{!! \Flute\Core\Modules\Studio\Fonts\ThemeFonts::link() !!}
@includeIf('flute::partials.theme-head')

@stack('styles')

@if (isset($sections['styles']))
    {!! $sections['styles'] !!}
@endif

@if ($isPartialRequest)
    @stack('scripts')

    @if (isset($sections['scripts']))
        {!! $sections['scripts'] !!}
    @endif
@endif

@if (!$isPartialRequest)
    {{-- Faces and the grid in one blocking request: the faces are only @font-face, their place in the cascade is free. --}}
    @bundle([
        'assets/fonts/involve/involve.css',
        'assets/fonts/unbounded/unbounded.css',
        'assets/fonts/onest/onest.css',
        'assets/fonts/geist/geist.css',
        'assets/fonts/emoji/emoji.css',
        'assets/css/libs/bootstrap-grid.min.css',
    ], 'css')
    <link rel="stylesheet" href="@asset('assets/css/libs/flute-select.css')" media="print" data-async-css>
    <link rel="stylesheet" href="@asset('assets/css/libs/filepond.min.css')" media="print" data-async-css>
    <link rel="stylesheet" href="@asset('assets/css/libs/filepond-plugin-image-preview.min.css')" media="print" data-async-css>

    <script src="@asset('assets/js/htmx/core.js')" defer @nonce></script>
    <script src="@asset('assets/js/htmx/yoyo.js')" defer @nonce></script>

    <script src="@asset('assets/js/htmx/head.js')" defer fetchpriority="low" @nonce></script>
    <script src="@asset('assets/js/htmx/response-targets.js')" defer fetchpriority="low" @nonce></script>
    <script src="@asset('assets/js/htmx/idiomorph.js')" defer fetchpriority="low" @nonce></script>

    <script src="@asset('assets/js/htmx/loadingState.js')" defer fetchpriority="low" @nonce></script>

    <script @nonce>
        document.addEventListener('DOMContentLoaded', function() {
            @php echo Clickfwd\Yoyo\Services\Configuration::javascriptInitCode(false) @endphp
        });
    </script>
@endif
