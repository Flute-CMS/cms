@props(['items' => null])
@php
    $items = $items ?? navbar()->all();
@endphp
{{-- navigation.js moves each panel into one shared card and handles hover intent and the keyboard. --}}
<div class="navbar-dropdown" data-navbar-morph data-more-label="{{ __('def.more') }}">
    <div class="navbar-dropdown__items">
        @foreach ($items as $item)
            @if (count($item['children']) === 0)
                <a href="{{ $item['url'] }}" data-nav-link="top"
                    @if ($item['new_tab']) target="_blank" rel="noopener" @endif
                    class="navbar-dropdown__item {{ active($item['url']) }}"
                    itemprop="url">
                    @if (!empty($item['icon']))
                        <x-icon class="navbar-dropdown__item-icon" path="{{ $item['icon'] }}" aria-hidden="true" />
                    @endif
                    <span itemprop="name">{{ transValue($item['title']) }}</span>
                </a>
            @else
                @php
                    $panelId = 'navbar-panel-' . $item['id'];
                    $sectionCount = collect($item['children'])->filter(fn ($c) => !empty($c['children']))->count();
                    $hasSections = $sectionCount > 0;
                    $cols = !$hasSections && count($item['children']) > 6 ? 2 : 1;
                @endphp
                <div class="navbar-dropdown__group" data-nav-group>
                    <button type="button" class="navbar-dropdown__item navbar-dropdown__trigger"
                        data-morph-trigger="{{ $item['id'] }}" aria-expanded="false" aria-controls="{{ $panelId }}">
                        @if (!empty($item['icon']))
                            <x-icon class="navbar-dropdown__item-icon" path="{{ $item['icon'] }}" aria-hidden="true" />
                        @endif
                        <span>{{ transValue($item['title']) }}</span>
                        <x-icon class="navbar-dropdown__chevron" path="sl.linear.alt-arrow-down" aria-hidden="true" />
                    </button>

                    <div class="navbar-dropdown__panel" id="{{ $panelId }}" data-morph-content="{{ $item['id'] }}"
                        hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true">
                        <div class="navbar-dropdown__grid {{ $hasSections ? 'has-sections' : 'cols-' . $cols }}"
                            @if ($hasSections) style="--dd-cols: {{ min($sectionCount, 4) }}" @endif>
                            @foreach ($item['children'] as $child)
                                @if (!empty($child['children']))
                                    <div class="navbar-dropdown__section">
                                        <div class="navbar-dropdown__section-title">{{ transValue($child['title']) }}</div>
                                        @foreach ($child['children'] as $subChild)
                                            @include('flute::components.header.nav-menu-link', ['link' => $subChild])
                                        @endforeach
                                    </div>
                                @else
                                    @include('flute::components.header.nav-menu-link', ['link' => $child])
                                @endif
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif
        @endforeach
    </div>
</div>
