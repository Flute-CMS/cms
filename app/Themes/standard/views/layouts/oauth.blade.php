<!DOCTYPE html>
@php
    $_mode = config('app.change_theme', true)
        ? cookie()->get('theme', config('app.default_theme', 'dark'))
        : config('app.default_theme', 'dark');
@endphp
<html lang="{{ \Flute\Core\Seo\SeoHead::langTag((string) app()->getLang()) }}" data-theme="{{ $_mode }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="dark light">

    <title>@yield('title', transConfig('app.name'))</title>

    <link rel="icon" href="@asset('favicon.ico')?v={{ file_exists(public_path('favicon.ico')) ? filemtime(public_path('favicon.ico')) : 1 }}">
    <link rel="shortcut icon" href="@asset('favicon.ico')?v={{ file_exists(public_path('favicon.ico')) ? filemtime(public_path('favicon.ico')) : 1 }}">
    <link rel="apple-touch-icon" href="@asset('favicon.ico')?v={{ file_exists(public_path('favicon.ico')) ? filemtime(public_path('favicon.ico')) : 1 }}">

    <link rel="stylesheet" href="@asset('assets/fonts/onest/onest.css')">
    @at(tt('assets/sass/app.scss'))
    {!! \Flute\Core\Modules\Studio\Fonts\ThemeFonts::link() !!}
    @includeIf('flute::partials.theme-head')
    @include('flute::partials.colors')

    @stack('styles')
</head>


<body class="oauth-layout">
    @stack('content')
</body>

</html>
