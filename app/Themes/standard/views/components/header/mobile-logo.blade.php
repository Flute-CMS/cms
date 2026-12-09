@php
    $_brand = site_brand();
@endphp
<a class="navbar__mobile-logo" href="{{ url('/') }}"
    aria-label="{{ $_brand['name'] }} · {{ __('def.home') }}" itemprop="url">
    <img class="navbar__mobile-logo-img navbar__mobile-logo-img--dark"
        src="{{ asset($_brand['logo']['dark']) }}" @if ($__s = $_brand['logoSize']['dark'] ?? null) width="{{ $__s[0] }}" height="{{ $__s[1] }}" @endif
        alt="{{ $_brand['name'] }}" itemprop="logo" fetchpriority="high" decoding="async">
    <img class="navbar__mobile-logo-img navbar__mobile-logo-img--light"
        src="{{ asset($_brand['logo']['light']) }}" @if ($__s = $_brand['logoSize']['light'] ?? null) width="{{ $__s[0] }}" height="{{ $__s[1] }}" @endif
        alt="{{ $_brand['name'] }}" itemprop="logo" fetchpriority="high" decoding="async">
    <span class="navbar__mobile-logo-name">{{ $_brand['name'] }}</span>
</a>
