@props(['showText' => false])
@php
    $_brand = site_brand();
    $_brandText = $showText || $_brand['showName'];
@endphp
<a class="navbar__content-logo" href="{{ url('/') }}" aria-label="{{ $_brand['name'] }} · {{ __('def.home') }}" itemprop="url">
    <span class="navbar__logo navbar__logo-dark">
        <img src="{{ asset($_brand['logo']['dark']) }}" @if ($__s = $_brand['logoSize']['dark'] ?? null) width="{{ $__s[0] }}" height="{{ $__s[1] }}" @endif
            alt="{{ $_brand['name'] }}" itemprop="logo" fetchpriority="high" decoding="async">
    </span>
    <span class="navbar__logo navbar__logo-light">
        <img src="{{ asset($_brand['logo']['light']) }}" @if ($__s = $_brand['logoSize']['light'] ?? null) width="{{ $__s[0] }}" height="{{ $__s[1] }}" @endif
            alt="{{ $_brand['name'] }}" itemprop="logo" fetchpriority="high" decoding="async">
    </span>
    <span class="navbar__logo-name" @if (!$_brandText) hidden @endif>{{ $_brand['name'] }}</span>
</a>
