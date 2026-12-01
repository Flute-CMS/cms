@yield('meta')
@stack('head')

@if ($nickStylesUrl = \Flute\Core\Services\NicknameStyleService::stylesheetUrl())
    <link rel="stylesheet" href="{{ $nickStylesUrl }}" data-nick-styles>
@endif

@if (isset($sections['head']))
    {!! $sections['head'] !!}
@endif

@php($_appleIcon = \Flute\Core\Seo\AppIcons::url(\Flute\Core\Seo\AppIcons::APPLE))
@if ($_appleIcon !== null)
    <link rel="icon" type="image/png" sizes="32x32" href="{{ \Flute\Core\Seo\AppIcons::url('favicon-32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ \Flute\Core\Seo\AppIcons::url('favicon-16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ $_appleIcon }}">
@else
    <link rel="icon" href="@asset('favicon.ico')?v={{ file_exists(public_path('favicon.ico')) ? filemtime(public_path('favicon.ico')) : 1 }}">
    <link rel="apple-touch-icon" href="@asset('favicon.ico')?v={{ file_exists(public_path('favicon.ico')) ? filemtime(public_path('favicon.ico')) : 1 }}">
@endif
<link rel="manifest" href="{{ url('manifest.webmanifest') }}">

@if (!$isPartialRequest)
    {{-- Preload all three subsets of the default face (Geist) and no other: a late subset re-renders every line and delays LCP. --}}
    <link rel="preload" href="@asset('assets/fonts/geist/Geist-latin.woff2')" as="font" type="font/woff2" crossorigin fetchpriority="high">
    <link rel="preload" href="@asset('assets/fonts/geist/Geist-cyrillic.woff2')" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="@asset('assets/fonts/geist/Geist-latin-ext.woff2')" as="font" type="font/woff2" crossorigin>
@endif
