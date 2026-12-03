@php
    // The aside, its header row and the overlay are the theme's; the blocks inside come from the shell.sidebar zone.
    $_shell = section_zone_regions('shell.sidebar', ['start', 'center']);
@endphp
<aside class="sidebar-nav" id="sidebar-nav" data-sidebar>
    <div class="sidebar-nav__header">
        @if (frame('sidebar.header') === 'title')
            <span class="sidebar-nav__title">{{ __('def.navigation') }}</span>
        @endif
        {!! $_shell['start'] !!}
        @include('flute::partials.sidebar-nav-toggle')
        <button type="button" class="sidebar-nav__icon-btn sidebar-nav__mobile-close" id="sidebar-mobile-close"
            aria-label="{{ __('def.close') }}">
            <x-icon path="tb.outline.x" />
        </button>
    </div>

    {!! $_shell['center'] !!}

    <div class="sidebar-nav__footer">{!! $_shell['end'] !!}{!! $_shell['controls'] !!}</div>
</aside>

<div class="sidebar-nav__overlay" id="sidebar-overlay" aria-hidden="true"></div>
