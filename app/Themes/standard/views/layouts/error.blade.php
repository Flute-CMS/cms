<!DOCTYPE html>
@php
    $_currentThemeMode = color_scheme();
    $_themeColors = app('flute.view.manager')->getColors($_currentThemeMode);
    $_navStyle = frame('header.layout') === 'side' ? 'sidebar' : 'default';
    $_sidebarCollapsed = cookie()->get('sidebar_collapsed') === 'true' ? 'true' : 'false';
    $_designPreset = $_themeColors['--design-preset'] ?? 'default';
    // Same html attributes as layouts.app: the header's responsive rules key off them.
    $_containerWidth = match (frame('content.width')) {
        'full' => 'fullwidth',
        'wide' => 'wide',
        default => 'container',
    };
    $_footerType = frame('footer.layout') === 'columns' ? 'expanded' : 'default';
    $_mobileNavMode = frame('mobile.nav') === 'drawer' ? 'empty' : navbar()->mobileNavMode(4);
@endphp
<html lang="{{ \Flute\Core\Seo\SeoHead::langTag((string) app()->getLang()) }}" data-theme="{{ $_currentThemeMode }}" @if (theme_scheme()) data-scheme-fixed @endif data-nav-style="{{ $_navStyle }}"
    data-sidebar-collapsed="{{ $_sidebarCollapsed }}"
    data-design-preset="{{ $_designPreset }}" data-container-width="{{ $_containerWidth }}"
    data-footer-type="{{ $_footerType }}" data-content-surface="{{ frame('content.surface') === 'flat' ? 'flat' : 'contained' }}"
    data-mobile-nav-mode="{{ $_mobileNavMode }}">

<head hx-head="append">
    @php
        $_final_title = '';
        if (\Illuminate\Support\Facades\View::hasSection('title')) {
            $_final_title = \Flute\Core\Template\SectionText::of('title');
        }
        $_final_title = \Flute\Core\Seo\SeoHead::title(
            (string) transValue((string) $_final_title),
            (string) transConfig('app.name'),
            (string) config('app.title_template', ':title — :site'),
        );

        $_final_description = transConfig('app.description');
        $_final_description = transValue($_final_description);

        // HTMX partial: omit navbar/footer; only content for #main swap
        $isPartialRequest = request()->htmx()->omitsLayoutShell();

        $__colors = app('flute.view.manager')->getColors();
        $lightThemeBg = $__colors['light']['--background'] ?? '#ffffff';
        $darkThemeBg = $__colors['dark']['--background'] ?? '#1c1c1e';
        $currentTheme = config('app.change_theme', true)
            ? cookie()->get('theme', config('app.default_theme', 'dark'))
            : config('app.default_theme', 'dark');
        $currentThemeBg = $currentTheme === 'light' ? $lightThemeBg : $darkThemeBg;
    @endphp
    @include('flute::partials.head-meta')
    <title>{{ $_final_title }}</title>
    @if (!$isPartialRequest)
        {{-- Partial error responses must not rewrite auth meta — overwrote the shell and looked like logout. --}}
        <meta name="auth" id="auth" content="{{ user()->isLoggedIn() ? 'true' : 'false' }}">
        <meta name="state-token"
            content="{{ md5(user()->isLoggedIn() . '_' . (user()->isLoggedIn() ? user()->id : '')) }}">
    @endif
    <meta name="google" content="notranslate" />
    <meta name="default-theme" content="{{ config('app.default_theme', 'dark') }}">
    <meta name="change-theme" content="{{ config('app.change_theme', true) ? 'true' : 'false' }}">
    <meta name="description" content="{{ $_final_description }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="application-name" content="{{ transConfig('app.name') }}">
    <meta name="apple-mobile-web-app-title" content="{{ transConfig('app.name') }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="color-scheme" content="dark light">
    <meta name="supported-color-schemes" content="dark light">
    <meta name="msapplication-TileColor" content="{{ $currentThemeBg }}">
    <meta name="msapplication-navbutton-color" content="{{ $currentThemeBg }}">
    <meta name="theme-color" id="theme-color-meta" content="{{ $currentThemeBg }}">
    <meta name="theme-color" content="{{ $lightThemeBg }}" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="{{ $darkThemeBg }}" media="(prefers-color-scheme: dark)">

    <meta property="og:title" content="{{ $_final_title }}">
    <meta property="og:description" content="{{ $_final_description }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ transConfig('app.name') }}">
    <meta property="og:locale" content="{{ \Flute\Core\Seo\SeoHead::ogLocale((string) app()->getLang()) }}">

    <meta name="htmx-config"
        content='{
        "defaultFocusScroll": false,
        "scrollIntoViewOnBoost": false,
        "refreshOnHistoryMiss": true,
        "getCacheBusterParam": false,
        "historyCacheSize": 0
    }'>
    <meta name="site_url" content="{{ config('app.url') }}">

    @yield('meta')
    @stack('head')

    @if (isset($sections['head']))
        {!! $sections['head'] !!}
    @endif

    <link rel="icon" href="@asset('favicon.ico')?v={{ file_exists(public_path('favicon.ico')) ? filemtime(public_path('favicon.ico')) : 1 }}">
    <link rel="shortcut icon" href="@asset('favicon.ico')?v={{ file_exists(public_path('favicon.ico')) ? filemtime(public_path('favicon.ico')) : 1 }}">
    <link rel="apple-touch-icon" href="@asset('favicon.ico')?v={{ file_exists(public_path('favicon.ico')) ? filemtime(public_path('favicon.ico')) : 1 }}">

    @include('flute::partials.background')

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
        <link rel="preload" href="@asset('assets/fonts/onest/Onest-latin.woff2')" as="font" type="font/woff2" crossorigin>
        <link rel="preload" href="@asset('assets/fonts/onest/Onest-cyrillic.woff2')" as="font" type="font/woff2" crossorigin>
        <link rel="stylesheet" href="@asset('assets/fonts/onest/onest.css')">
        <link rel="stylesheet" href="@asset('assets/fonts/unbounded/unbounded.css')">
        <link rel="stylesheet" href="@asset('grid')" type='text/css'>

        @include('ui::partials.kit-styles')
        @at(tt('assets/sass/app.scss'))
        {!! \Flute\Core\Template\ScopedStyles::MARKER !!}
        {!! \Flute\Core\Modules\Studio\Fonts\ThemeFonts::link() !!}
        @includeIf('flute::partials.theme-head')

        <script src="@asset('assets/js/htmx/core.js')" @nonce></script>
        <script src="@asset('assets/js/htmx/yoyo.js')" @nonce></script>

        <script src="@asset('assets/js/htmx/head.js')" @nonce></script>
        <script src="@asset('assets/js/htmx/response-targets.js')" @nonce></script>
        <script src="@asset('assets/js/htmx/idiomorph.js')" @nonce></script>

        <script src="@asset('assets/js/htmx/loadingState.js')" @nonce></script>

        <script @nonce>@php echo Clickfwd\Yoyo\Services\Configuration::javascriptInitCode(false) @endphp</script>
    @endif

    @include('flute::partials.colors')

    @include('flute::partials.theme-color')

    {{-- In <head> like layouts.app: the header's deferred global-search script reads
         window.Flute.escapeHtml, and body-end is too late for it. --}}
    @at('Core/Template/Resources/js/flute-bridge.js')
    @at('Core/Template/Resources/js/flute-actions.js')
    @at('Core/Template/Resources/js/scoped-styles.js')
</head>

@php
    // A page that sets $bare is shown without the site's navigation: while the site is closed its links lead nowhere.
    $_bare = !empty($bare);
    $_skeleton = $isPartialRequest || $_bare ? null : site_skeleton($__env, get_defined_vars());
@endphp

<body hx-ext="head-support, loading-states, morph, response-targets" hx-history="false"
    hx-headers='{"X-CSRF-Token": "{{ csrf_token() }}"}' itemscope itemtype="https://schema.org/WebPage"
    @if ($_skeleton !== null) data-fs-skeleton @endif>

    @if ($_skeleton !== null)
        {!! $_skeleton !!}
    @else
        @if (!$isPartialRequest && !$_bare)
            <x-sidebar-nav />
        @endif

        @includeWhen(!$isPartialRequest && !$_bare, 'flute::layouts.header')

        <main id="main" class="main-animation" hx-history-elt>
            @includeWhen(!$isPartialRequest, 'flute::partials.loader')

            @include('flute::partials.flash')

            @stack('content')

            @if (isset($sections['content']))
                {!! $sections['content'] !!}
            @endif
        </main>
    @endif

    @stack('content-after')

    @if (isset($sections['content-after']))
        {!! $sections['content-after'] !!}
    @endif

    @includeIf('flute::partials.confirmation')

    @if (!$isPartialRequest)
        <div id="alerts-container">
            @stack('toast-container')

            @if (isset($sections['toast-container']))
                {!! $sections['toast-container'] !!}
            @endif
        </div>

        @if (!$_bare)
            @includeIf('flute::components.right-sidebar')
            @includeIf('flute::components.tab-bar')
        @endif

        <div id="modals">
            @include('flute::partials.default-modals')

            @stack('modals')

            @if (isset($sections['modals']))
                {!! $sections['modals'] !!}
            @endif
        </div>

        @includeIf('flute::components.user-card')
    @endif

    @includeWhen(!$isPartialRequest && !$_bare && $_skeleton === null, 'flute::layouts.footer')

    @if (!$isPartialRequest)
        <div class="footer-scripts">
            @stack('footer')

            @if (!$_bare && isset($sections['footer']))
                {!! $sections['footer'] !!}
            @endif
        </div>

        <script src="@asset('assets/js/libs/a11y-dialog.js')" defer @nonce></script>
        <script src="@asset('assets/js/libs/floating.js')" defer @nonce></script>
        {{-- The header's auth modal is a wire form: without flute-ui.js it submits
             natively and leaves the browser on the raw /wire response. --}}
        @include('ui::partials.flute-ui-scripts', ['bundle' => true])
        <script type="module" @nonce>import * as F from "@at('Core/UI/Resources/assets/third-party/floating-ui.js', true)";window.FloatingUIDOM=F;</script>
        <script type="module" src="@at('Core/UI/Resources/assets/kit/state.js', true)" @nonce></script>
        @include('ui::partials.overlay-scripts', ['module' => true])
        <script type="module" src="@at('Core/UI/Resources/assets/kit/sheet.js', true)" @nonce></script>
        @include('ui::partials.menu-scripts', ['bundle' => true])
        @include('ui::partials.toast-scripts', ['bundle' => true])
        <script type="module" src="@at('Core/UI/Resources/assets/kit/notice.js', true)" @nonce></script>
        @include('ui::partials.tabs-scripts', ['bundle' => true])
        @include('ui::partials.controls-scripts', ['module' => true])
        <script src="@asset('assets/js/app/core.js')" defer @nonce></script>
        <script src="@asset('assets/js/app/dom.js')" defer @nonce></script>
        <script src="@asset('assets/js/app/profile-links.js')" defer @nonce></script>
        <script src="@asset('assets/js/app/notifications.js')" defer @nonce></script>
        @include('ui::partials.translation-scripts')
        <script src="@asset('assets/js/app/connectivity.js')" defer @nonce></script>
        <script src="@asset('assets/js/app.js')" defer @nonce></script>
        <script src="@asset('assets/js/libs/nprogress.js')" defer @nonce></script>

        <script src="@asset('assets/js/libs/flute-select.js')" defer @nonce></script>
        <link rel="stylesheet" href="@asset('assets/css/libs/flute-select.css')" type='text/css'>

        @at(tt('assets/scripts/third-party/simplebar.js'))
        @at(tt('assets/scripts/third-party/tinycolor.js'))
        @at(tt('assets/scripts/core/utils.js'))
        @at(tt('assets/scripts/core/password-toggle.js'))
        @at(tt('assets/scripts/core/filepond.js'))
        @at(tt('assets/scripts/ui/bottom-sheet.js'))
        @at(tt('assets/scripts/ui/user-card.js'))
        @at(tt('assets/scripts/ui/select.js'))

        @at(tt('assets/scripts/runtime/nav-active.js'))
        @at(tt('assets/scripts/ui/sidebar-nav.js'))

        @include('flute::layouts.partials.runtime-scripts')
        @include('ui::partials.color-scripts', ['module' => true])
        @include('ui::partials.choice-scripts', ['bundle' => true])

        @include('flute::partials.toasts')

        @stack('scripts')

        @if (isset($sections['scripts']))
            {!! $sections['scripts'] !!}
        @endif
    @endif
</body>

</html>
