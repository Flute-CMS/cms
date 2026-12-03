@php($brand = site_brand())
<a class="sidebar-nav__logo" href="{{ url('/') }}" aria-label="{{ $brand['name'] }}" hx-boost="true"
    hx-target="#main" hx-swap="outerHTML transition:true">
    <img class="sidebar-nav__logo-img sidebar-nav__logo-img--dark"
        src="{{ asset($brand['logo']['dark']) }}" @if ($__s = $brand['logoSize']['dark'] ?? null) width="{{ $__s[0] }}" height="{{ $__s[1] }}" @endif alt="" decoding="async">
    <img class="sidebar-nav__logo-img sidebar-nav__logo-img--light"
        src="{{ asset($brand['logo']['light']) }}" @if ($__s = $brand['logoSize']['light'] ?? null) width="{{ $__s[0] }}" height="{{ $__s[1] }}" @endif alt="" decoding="async">
    <span class="sidebar-nav__logo-text">{{ $brand['name'] }}</span>
</a>
