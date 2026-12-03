{{-- One navbar dropdown row: title, optional description; the icon is a plain glyph, never a tile. --}}
<x-nav-anchor :href="$link['url']" :new-tab="$link['new_tab']" :class="\Illuminate\Support\Arr::toCssClasses(['navbar-dropdown__menu-link', 'navbar-dropdown__menu-link--icon' => !empty($link['icon'])])">
    @if (!empty($link['icon']))
        <x-icon class="navbar-dropdown__menu-icon" path="{{ $link['icon'] }}" aria-hidden="true" />
    @endif
    <span class="navbar-dropdown__menu-title">{{ transValue($link['title']) }}</span>
    @if (!empty($link['description']))
        <span class="navbar-dropdown__menu-desc">{{ transValue($link['description']) }}</span>
    @endif
</x-nav-anchor>
