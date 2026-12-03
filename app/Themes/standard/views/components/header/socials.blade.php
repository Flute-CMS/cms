@props([
    'mode' => 'icons',
    'limit' => null,
])
@php
    $_socials = footer()->socials()->all();
    if (!empty($limit)) {
        $_socials = array_slice($_socials, 0, (int) $limit);
    }
@endphp
@if (!empty($_socials))
    <div class="navbar__socials navbar__socials--{{ $mode }}" itemscope itemtype="https://schema.org/Organization">
        @foreach ($_socials as $social)
            <a href="{{ \Flute\Core\Support\UrlSupport::external((string) $social->url) ?? url((string) $social->url) }}"
                @if ($mode === 'icons') data-tooltip="{{ transValue($social->name) }}" @endif
                aria-label="{{ transValue($social->name) }}" target="_blank" rel="noopener" itemprop="sameAs">
                <x-icon :path="$social->icon" aria-hidden="true" />
                @if ($mode !== 'icons')
                    <span class="navbar__socials-label">{{ transValue($social->name) }}</span>
                @endif
            </a>
        @endforeach
    </div>
@endif
