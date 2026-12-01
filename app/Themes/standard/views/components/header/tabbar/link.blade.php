@props(['item'])

@php
    $_active = trim((string) active($item['url'])) !== '';
@endphp

<a href="{{ $item['url'] }}"
    @if ($item['new_tab']) target="_blank" rel="noopener" @endif
    class="tabbar__item {{ $_active ? 'active' : '' }}"
    @if ($_active) aria-current="page" @endif
    itemprop="url">
    <span class="tabbar__item-icon">
        <x-icon path="{{ $item['icon'] ?: 'sl.linear.document-text' }}" />
    </span>
    <span class="tabbar__item-label" itemprop="name">{{ transValue($item['title']) }}</span>
</a>
