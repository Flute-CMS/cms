@php
    $_siteName ??= transConfig('app.name');
    $_seoBase = \Flute\Core\Seo\SeoHead::base();
    $_seoLocales = $pageLanguages['locales'] ?? array_values(array_map('strval', (array) config('lang.available')));
    $_seoLocale = $pageLanguages['content'] ?? (string) app()->getLang();
    $_seoQuery = request()->query->all();
    if (isset($pageLanguages) && !in_array((string) app()->getLang(), $_seoLocales, true)) {
        unset($_seoQuery['lang']);
        if ($_seoLocales[0] !== config('lang.locale')) {
            $_seoQuery['lang'] = $_seoLocales[0];
        }
    }
    $_canonical = \Flute\Core\Seo\SeoHead::canonical($_seoBase, request()->getPathInfo(), $_seoQuery, $_seoLocales);
    $_alternates = \Flute\Core\Seo\SeoHead::alternates($_seoBase, request()->getPathInfo(), $_seoQuery, $_seoLocales);
    $_langTag = \Flute\Core\Seo\SeoHead::langTag($_seoLocale);
    $isPartialRequest ??= request()->htmx()->omitsLayoutShell();
@endphp
@include('flute::partials.head-meta')
<title>{{ $_final_title }}</title>
<meta name="auth" id="auth" content="{{ user()->isLoggedIn() ? 'true' : 'false' }}">
<meta name="state-token"
    content="{{ md5(user()->isLoggedIn() . '_' . (user()->isLoggedIn() ? user()->id : '')) }}">
<meta name="google" content="notranslate" />
<meta name="default-theme" content="{{ theme_scheme() ?? config('app.default_theme', 'dark') }}">
<meta name="change-theme" content="{{ config('app.change_theme', true) && theme_scheme() === null ? 'true' : 'false' }}">
<meta name="description" content="{{ $_final_description }}">
<meta name="keywords" content="{{ $_final_keywords }}">
<meta name="robots" content="{{ $_final_robots }}">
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
<meta property="og:image" content="{{ $_final_og_image }}">
<meta property="og:url" content="{{ $_canonical }}">
<meta property="og:type" content="@yield('og_type', 'website')">
<meta property="og:site_name" content="{{ $_siteName }}">
<meta property="og:locale" content="{{ \Flute\Core\Seo\SeoHead::ogLocale($_seoLocale) }}">

<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $_final_title }}">
<meta name="twitter:description" content="{{ $_final_description }}">
<meta name="twitter:image" content="{{ $_final_twitter_image }}">

<meta name="htmx-config"
    content='{
    "defaultFocusScroll": false,
    "scrollIntoViewOnBoost": false,
    "refreshOnHistoryMiss": false,
    "getCacheBusterParam": false,
    "historyCacheSize": 0
}'>
<meta name="site_url" content="{{ config('app.url') }}">
<link rel="canonical" href="{{ $_canonical }}">
@foreach ($_alternates as $_hreflang => $_href)
    <link rel="alternate" href="{{ $_href }}" hreflang="{{ $_hreflang }}">
@endforeach

@unless ($isPartialRequest)
    {{ json_ld(\Flute\Core\Seo\JsonLd::page(
        $_seoBase,
        $_canonical,
        $_final_title,
        $_final_description,
        $_langTag,
        $_siteName,
        config('app.logo') ? asset(config('app.logo')) : '',
        request()->getPathInfo() === '/',
        $_seoCollection ?? false,
        $_seoEntity ?? [],
    )) }}
@endunless
