@php
    $_brand = site_brand();
@endphp
<a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" class="footer__logo footer__logo-dark" href="{{ url('/') }}" itemprop="url">
    <img src="{{ asset($_brand['logo']['dark']) }}" loading="lazy" decoding="async" alt="" @if ($__s = $_brand['logoSize']['dark'] ?? null) width="{{ $__s[0] }}" height="{{ $__s[1] }}" @endif itemprop="logo">
    <span class="footer__logo-name">{{ $_brand['name'] }}</span>
</a>

<a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" class="footer__logo footer__logo-light" href="{{ url('/') }}" itemprop="url">
    <img src="{{ asset($_brand['logo']['light']) }}" loading="lazy" decoding="async" alt="" @if ($__s = $_brand['logoSize']['light'] ?? null) width="{{ $__s[0] }}" height="{{ $__s[1] }}" @endif itemprop="logo">
    <span class="footer__logo-name">{{ $_brand['name'] }}</span>
</a>

@if (!empty(transConfig('app.footer_description')))
    <p class="footer__description" itemprop="description">{!! markdown()->parse('<span>' . __(transConfig('app.footer_description')) . '</span>') !!}</p>
@endif
