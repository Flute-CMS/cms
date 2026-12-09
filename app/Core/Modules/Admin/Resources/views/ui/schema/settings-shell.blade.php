@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    // Settings archetype shell: vertical section nav + per-section panel with a
    // contextual right rail. Panel switching reuses the generic data-flute-tabs
    // delegation in admin-tables-*.js (tab ids are section ids, not indexes).
    // Rail markup lives in ui/schema/rails/{type}.blade.php partials.
    $sections = $component->getChildren();
    // Rail search: `search` = [placeholder, no-results] translation keys.
    $search = (array) $component->getProp('search', []);
    $searchable = $search !== [];

    // Rail headings: sections that name a navGroup are bucketed under it (in
    // order of first appearance); ungrouped ones follow under `otherGroup`. With
    // no navGroup anywhere the rail stays one flat list.
    $navGroups = [];
    $grouped = false;
    foreach ($sections as $i => $section) {
        $key = (string) $section->getProp('navGroup', '');
        $grouped = $grouped || $key !== '';
        $navGroups[$key][] = [$i, $section];
    }
    if ($grouped && isset($navGroups[''])) {
        $ungrouped = $navGroups[''];
        unset($navGroups['']);
        $navGroups[(string) $component->getProp('otherGroup', '')] = $ungrouped;
    }
@endphp
@php $single = count($sections) === 1; @endphp
<div class="flute-settings @if($single) flute-settings--single @endif" data-flute-tabs>
    @unless($single)
    <div class="flute-settings__side">
        {{-- Narrow columns only: the rail folds behind this button; admin-tables-tabs.js toggles it. --}}
        @php $firstSection = $sections[0] ?? null; @endphp
        <button type="button" class="flute-settings__picker" data-flute-settings-picker aria-expanded="false">
            @if($firstSection && $firstSection->getProp('icon'))<x-icon :path="$firstSection->getProp('icon')" />@endif
            <span class="flute-settings__picker-label" data-flute-settings-picker-label>{{ $firstSection ? __($firstSection->getProp('label')) : '' }}</span>
            <x-icon path="sl.linear.alt-arrow-down" class="flute-settings__picker-chev" />
        </button>
        @if($searchable)
            <label class="flute-settings__search">
                <x-icon path="sl.linear.magnifer" />
                <input type="search" data-flute-settings-search autocomplete="off"
                    placeholder="{{ __($search[0] ?? '') }}"
                    aria-label="{{ __($search[0] ?? '') }}">
            </label>
        @endif
        <nav class="flute-settings__nav" role="tablist" aria-orientation="vertical">
            @foreach($navGroups as $groupKey => $items)
                <div class="flute-settings__navgroup" role="presentation">
                    @if($grouped && $groupKey !== '')
                        <span class="flute-settings__navheading">{{ __($groupKey) }}</span>
                    @endif
                    @foreach($items as [$i, $section])
                        <button
                            type="button"
                            class="flute-settings__navitem @if($i === 0) is-active @endif"
                            data-flute-tab="{{ $section->getProp('sectionId') }}"
                            id="settings-tab-{{ $section->getProp('sectionId') }}"
                            role="tab"
                            aria-selected="{{ $i === 0 ? 'true' : 'false' }}"
                            aria-controls="settings-panel-{{ $section->getProp('sectionId') }}"
                            tabindex="{{ $i === 0 ? '0' : '-1' }}"
                        >
                            @if($section->getProp('icon'))<x-icon :path="$section->getProp('icon')" />@endif
                            <span class="flute-settings__navmeta">
                                <span class="flute-settings__navlabel">{{ __($section->getProp('label')) }}</span>
                                @if($section->getProp('description'))
                                    <span class="flute-settings__navdesc">{{ __($section->getProp('description')) }}</span>
                                @endif
                            </span>
                        </button>
                    @endforeach
                </div>
            @endforeach
            @if($searchable)
                <p class="flute-settings__noresults" data-flute-settings-noresults hidden>{{ __($search[1] ?? '') }}</p>
            @endif
        </nav>
    </div>
    @endunless

    @include('admin::ui.schema.partials.tab-restore')
    <div class="flute-settings__panels">
        @if($searchable)
            <div class="flute-settings__searchempty" data-flute-settings-noresults hidden>
                <x-icon path="sl.linear.magnifer" />
                <p>{{ __($search[1] ?? '') }}</p>
            </div>
        @endif
        @foreach($sections as $i => $section)
            @php $rail = (string) $section->getProp('rail', ''); @endphp
            <div
                class="flute-settings__panel @if($i !== 0) is-hidden @endif @if($rail !== '') flute-settings__panel--with-rail @endif"
                data-flute-tab-panel="{{ $section->getProp('sectionId') }}"
                id="settings-panel-{{ $section->getProp('sectionId') }}"
                role="tabpanel"
                aria-labelledby="settings-tab-{{ $section->getProp('sectionId') }}"
            >
                <div class="flute-settings__content">
                    @php $pills = (array) $section->getProp('pills', []); @endphp
                    @if($pills !== [])
                        <div class="flute-settings__status">
                            @foreach($pills as $pill)
                                <span class="flute-pill flute-pill--ok" data-flute-when="{{ $pill['field'] }}" data-flute-when-value="1" hidden>
                                    <x-icon path="sl.linear.check-circle" />{{ __($pill['ok']) }}
                                </span>
                                <span class="flute-pill flute-pill--off" data-flute-when="{{ $pill['field'] }}" data-flute-when-value="0" hidden>
                                    {{ __($pill['off']) }}
                                </span>
                            @endforeach
                        </div>
                    @endif
                    @foreach((array) $section->getProp('banners', []) as $banner)
                        <div
                            class="flute-banner flute-banner--{{ $banner['tone'] ?? 'warn' }}"
                            data-flute-when="{{ $banner['field'] }}"
                            @isset($banner['value'])@if($banner['value'] !== null) data-flute-when-value="{{ $banner['value'] }}" @endif @endisset
                            hidden
                        >
                            <x-icon :path="($banner['tone'] ?? 'warn') === 'danger' ? 'sl.linear.danger-square' : 'sl.linear.danger-triangle'" />
                            <div>{!! __($banner['message']) !!}</div>
                        </div>
                    @endforeach
                    @foreach($section->getChildren() as $child)
                        {!! $render($child) !!}
                    @endforeach
                </div>

                @if($rail !== '')
                    <aside class="flute-settings__rail">
                        @includeIf('admin::ui.schema.rails.' . $rail, ['data' => (array) $section->getProp('railData', [])])
                    </aside>
                @endif
            </div>
        @endforeach
    </div>
</div>
