@php
    $_shell = section_zone_regions('shell.header');
@endphp
<header class="flute_header" data-header-sticky="{{ frame('header.sticky') ? 'on' : 'off' }}"
    data-header-transparent="{{ frame('header.transparent') ? 'on' : 'off' }}" itemscope
    itemtype="https://schema.org/WPHeader">
    <nav class="navbar" hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" itemscope
        itemtype="https://schema.org/SiteNavigationElement">
        <div class="container">
            <div class="row">
                <div class="col-md-12">
                    <div class="navbar__content">
                        <div class="navbar__left">
                            <button type="button" class="navbar__mobile-toggle" id="mobile-sidebar-toggle"
                                aria-label="{{ __('def.menu') }}" aria-controls="sidebar-nav" aria-expanded="false">
                                <x-icon path="sl.linear.list" />
                            </button>
                            {!! $_shell['start'] !!}
                        </div>

                        {{-- Own zone so the menu centres on the page, not in the gap
                             between an unequal logo cluster and action cluster. --}}
                        @if ($_shell['center'] !== '')
                            <div class="navbar__center">{!! $_shell['center'] !!}</div>
                        @endif

                        @auth
                            <ul class="navbar__actions" aria-label="{{ __('def.user_actions') }}">{!! $_shell['end'] !!}{!! $_shell['controls'] !!}</ul>
                        @else
                            <ul class="navbar__actions login" aria-label="{{ __('def.auth_actions') }}">{!! $_shell['end'] !!}{!! $_shell['controls'] !!}</ul>
                        @endauth
                    </div>
                </div>
            </div>
        </div>
    </nav>
</header>
