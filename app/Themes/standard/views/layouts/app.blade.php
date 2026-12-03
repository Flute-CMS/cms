<!DOCTYPE html>
@php
    $_currentThemeMode = color_scheme();
    $_themeColors = app('flute.view.manager')->getColors($_currentThemeMode);
    $_navStyle = frame('header.layout') === 'side' ? 'sidebar' : 'default';
    $_sidebarCollapsed = cookie()->get('sidebar_collapsed') === 'true' ? 'true' : 'false';
    $_designPreset = $_themeColors['--design-preset'] ?? 'default';
    $_containerWidth = match (frame('content.width')) {
        'full' => 'fullwidth',
        'wide' => 'wide',
        default => 'container',
    };
    $_footerType = frame('footer.layout') === 'columns' ? 'expanded' : 'default';
    $_tabbarLimit = 4;
    $_mobileNavMode = frame('mobile.nav') === 'drawer' ? 'empty' : navbar()->mobileNavMode($_tabbarLimit);
@endphp
<html lang="{{ \Flute\Core\Seo\SeoHead::langTag((string) app()->getLang()) }}" data-theme="{{ $_currentThemeMode }}" @if (theme_scheme()) data-scheme-fixed @endif data-nav-style="{{ $_navStyle }}"
    data-sidebar-collapsed="{{ $_sidebarCollapsed }}"
    data-design-preset="{{ $_designPreset }}" data-container-width="{{ $_containerWidth }}"
    data-footer-type="{{ $_footerType }}" data-content-surface="{{ frame('content.surface') === 'flat' ? 'flat' : 'contained' }}"
    data-mobile-nav-mode="{{ $_mobileNavMode }}">

<head hx-head="append">
    @php
        $_siteName = transConfig('app.name');
        $_final_title = page()->title;
        $_exact_title = empty($_final_title) && \Illuminate\Support\Facades\View::hasSection('seo_title');
        if ($_exact_title) {
            $_final_title = \Flute\Core\Template\SectionText::of('seo_title');
        } elseif (empty($_final_title) && \Illuminate\Support\Facades\View::hasSection('title')) {
            $_final_title = \Flute\Core\Template\SectionText::of('title');
        }
        $_final_title = \Flute\Core\Seo\SeoHead::title(
            (string) transValue((string) $_final_title),
            (string) $_siteName,
            (string) config('app.title_template', ':title — :site'),
            $_exact_title,
        );

        $_final_description = page()->description;
        if (empty($_final_description) && \Illuminate\Support\Facades\View::hasSection('description')) {
            $_final_description = \Flute\Core\Template\SectionText::of('description');
        }
        if (empty($_final_description)) {
            $_final_description = transConfig('app.description');
        }
        $_final_description = transValue($_final_description);

        $_final_keywords = page()->keywords;
        if (empty($_final_keywords) && \Illuminate\Support\Facades\View::hasSection('keywords')) {
            $_final_keywords = \Flute\Core\Template\SectionText::of('keywords');
        }
        if (empty($_final_keywords)) {
            $_final_keywords = transConfig('app.keywords');
        }

        if (config('app.maintenance_mode')) {
            $_final_robots = 'noindex, nofollow';
        } elseif (request()->attributes->get('_noindex') === true) {
            $_final_robots = 'noindex, follow';
        } else {
            $_final_robots = page()->robots;
            if (empty($_final_robots) && \Illuminate\Support\Facades\View::hasSection('robots')) {
                $_final_robots = \Flute\Core\Template\SectionText::of('robots');
            }
            if (empty($_final_robots)) {
                $_final_robots = config('app.robots', 'index, follow');
            }
        }

        $_final_og_image = page()->og_image;
        if (empty($_final_og_image) && \Illuminate\Support\Facades\View::hasSection('og_image')) {
            $_final_og_image = \Flute\Core\Template\SectionText::of('og_image');
        }
        $_final_og_image = asset($_final_og_image ?: (config('app.og_image') ?: 'assets/img/social-image.jpg'));

        $_final_twitter_image = page()->og_image;
        if (empty($_final_twitter_image) && \Illuminate\Support\Facades\View::hasSection('twitter_image')) {
            $_final_twitter_image = \Flute\Core\Template\SectionText::of('twitter_image');
        }
        $_final_twitter_image = $_final_twitter_image ? asset($_final_twitter_image) : $_final_og_image;

        $isPartialRequest = request()->htmx()->omitsLayoutShell();

        $__colors = app('flute.view.manager')->getColors();
        $lightThemeBg = $__colors['light']['--background'] ?? '#ffffff';
        $darkThemeBg = $__colors['dark']['--background'] ?? '#1c1c1e';
        $currentTheme = color_scheme();
        $currentThemeBg = $currentTheme === 'light' ? $lightThemeBg : $darkThemeBg;
    @endphp
    @include('flute::layouts.partials.head-seo')
    @include('flute::layouts.partials.head-links')
    @includeWhen(!$isPartialRequest, 'ui::partials.kit-styles')
    @include('flute::layouts.partials.head-assets')
    {{-- Partial answers skip the head scripts: hx-head="append" keeps the shell's copies. --}}
    @includeWhen(!$isPartialRequest, 'flute::layouts.partials.head-scripts')

</head>

@php
    $_skeleton = $isPartialRequest ? null : site_skeleton($__env, get_defined_vars());
@endphp

<body hx-ext="head-support, loading-states, morph, response-targets" hx-history="false"
    hx-headers='{"X-CSRF-Token": "{{ csrf_token() }}"}' itemscope itemtype="https://schema.org/WebPage"
    @if ($_skeleton !== null) data-fs-skeleton @endif>

    @if (!$isPartialRequest)
        <a class="skip-link" href="#main">{{ __('def.skip_to_content') }}</a>
    @endif

    @if ($_skeleton !== null)
        {!! $_skeleton !!}
    @else
        @if (!$isPartialRequest)
            <x-sidebar-nav />
            @include('flute::layouts.header')
        @endif

        @include('flute::layouts.main')
        @includeWhen($isPartialRequest && user()->isLoggedIn() && payments()->isTopUpAvailable(), 'flute::layouts.partials.balance-amount', ['oob' => true])

        @if (!$isPartialRequest)
            @include('flute::layouts.footer')
        @endif
    @endif

    @include('flute::layouts.partials.overlays')

    @includeWhen(!$isPartialRequest, 'flute::layouts.partials.scripts')
</body>

</html>
