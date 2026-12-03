@props(['children', 'level' => 0])

{{-- Children with their own children are titled sections, never accordions: a sheet is short. --}}
@foreach ($children as $child)
    @if (!empty($child['children']) && count($child['children']) > 0)
        <div class="tabbar-sheet__group" data-level="{{ $level }}" role="group"
            aria-label="{{ transValue($child['title']) }}">
            <p class="tabbar-sheet__group-title">{{ transValue($child['title']) }}</p>
            <div class="tabbar-sheet__items">
                <x-header.tabbar.dropdown-children :children="$child['children']" :level="$level + 1" />
            </div>
        </div>
    @else
        @php
            $_active = trim((string) active($child['url'])) !== '';
        @endphp
        <x-nav-anchor :href="$child['url']" :new-tab="$child['new_tab']"
            class="tabbar-sheet__item {{ $_active ? 'is-active' : '' }}"
            :aria-current="$_active ? 'page' : null"
            itemprop="url">
            @if ($child['icon'])
                <span class="tabbar-sheet__item-icon">
                    <x-icon path="{{ $child['icon'] }}" />
                </span>
            @endif
            <span class="tabbar-sheet__item-text">
                <span class="tabbar-sheet__item-title" itemprop="name">{{ transValue($child['title']) }}</span>
                @if (!empty($child['description']))
                    <span class="tabbar-sheet__item-desc">{{ transValue($child['description']) }}</span>
                @endif
            </span>
            @if ($child['new_tab'])
                <x-icon path="sl.linear.arrow-right-up" class="tabbar-sheet__item-external" />
            @endif
        </x-nav-anchor>
    @endif
@endforeach
