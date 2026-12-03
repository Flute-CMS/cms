@php
    $isOpenGroup = static function (array $item) use (&$isOpenGroup): bool {
        foreach ($item['children'] as $child) {
            if (is_active($child['url']) || (!empty($child['children']) && $isOpenGroup($child))) {
                return true;
            }
        }

        return false;
    };
@endphp
<nav class="sidebar-nav__nav" aria-label="{{ __('def.menu') }}" data-sidebar-scroll hx-boost="true" hx-target="#main"
    hx-swap="outerHTML transition:true">
    <div class="sidebar-nav__items">
        @foreach (navbar()->all() as $item)
            @if (count($item['children']) === 0)
                <a href="{{ $item['url'] }}" @if ($item['new_tab']) target="_blank" rel="noopener" @endif
                    class="sidebar-nav__item {{ active($item['url']) }}" data-nav-link="side"
                    data-sidebar-label="{{ transValue($item['title']) }}">
                    @if ($item['icon'])
                        <x-icon path="{{ $item['icon'] }}" class="sidebar-nav__item-icon" aria-hidden="true" />
                    @endif
                    <span class="sidebar-nav__item-text">{{ transValue($item['title']) }}</span>
                </a>
            @else
                @php
                    $groupId = 'sidebar-group-' . $item['id'];
                    $isOpen = $isOpenGroup($item);
                @endphp
                <div class="sidebar-nav__group{{ $isOpen ? ' is-open' : '' }}" data-sidebar-group>
                    <button type="button" class="sidebar-nav__item{{ $isOpen ? ' has-active' : '' }}"
                        data-sidebar-group-trigger aria-expanded="{{ $isOpen ? 'true' : 'false' }}"
                        aria-controls="{{ $groupId }}" data-sidebar-label="{{ transValue($item['title']) }}">
                        @if ($item['icon'])
                            <x-icon path="{{ $item['icon'] }}" class="sidebar-nav__item-icon" aria-hidden="true" />
                        @endif
                        <span class="sidebar-nav__item-text">{{ transValue($item['title']) }}</span>
                        <x-icon path="sl.linear.alt-arrow-right" class="sidebar-nav__chevron" aria-hidden="true" />
                    </button>

                    <div class="sidebar-nav__submenu" id="{{ $groupId }}" data-sidebar-submenu>
                        <div class="sidebar-nav__submenu-inner">
                            <div class="sidebar-nav__flyout-title" aria-hidden="true">
                                {{ transValue($item['title']) }}</div>
                            @foreach ($item['children'] as $child)
                                @if (!empty($child['children']))
                                    <div class="sidebar-nav__sublabel">{{ transValue($child['title']) }}</div>
                                    @foreach ($child['children'] as $subChild)
                                        @include('flute::partials.sidebar-nav-link', ['link' => $subChild])
                                    @endforeach
                                @else
                                    @include('flute::partials.sidebar-nav-link', ['link' => $child])
                                @endif
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif
        @endforeach
    </div>

    @stack('sidebar-nav')

    @if (isset($sections['sidebar-nav']))
        {!! $sections['sidebar-nav'] !!}
    @endif
</nav>
