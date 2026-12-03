<x-nav-anchor :href="$link['url']" :new-tab="$link['new_tab']" class="sidebar-nav__subitem {{ active($link['url']) }}" data-nav-link="side">
    @if (!empty($link['icon']))
        <x-icon path="{{ $link['icon'] }}" class="sidebar-nav__subitem-icon" aria-hidden="true" />
    @endif
    <span class="sidebar-nav__subitem-text">{{ transValue($link['title']) }}</span>
</x-nav-anchor>
