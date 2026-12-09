@php
    $groupOrder = ['account', 'personal', 'billing', 'other'];
    $navGroups = $tabs
        ->groupBy(static fn (array $tab) => in_array($tab['group'] ?? null, $groupOrder, true) ? $tab['group'] : 'other')
        ->sortBy(static fn ($items, string $group) => array_search($group, $groupOrder, true));
@endphp
{{-- data-us-view drives the phone layout only: "list" = nav screen, "detail" = tab screen. --}}
<div class="user-settings" data-user-settings data-us-view="list"
    data-us-dirty-confirm="{{ __('profile.edit.shell.discard_confirm') }}">
    <aside class="user-settings__sidebar">
        <header class="user-settings__sidebar-head">
            <span class="user-settings__title">{{ __('def.settings') }}</span>
            <button type="button" class="user-settings__icon-btn user-settings__close--list" data-modal-close
                aria-label="{{ __('def.close') }}">
                <x-icon path="tb.outline.x" />
            </button>
        </header>

        <nav class="user-settings__nav" aria-label="{{ __('def.settings') }}">
            @foreach ($navGroups as $group => $items)
                <div class="user-settings__group">
                    @if ($navGroups->count() > 1 && $items->count() > 1)
                        <h3 class="user-settings__group-title">{{ __('profile.edit.shell.groups.' . $group) }}</h3>
                    @endif
                    <ul>
                        @foreach ($items as $tab)
                            <li>
                                <a hx-get="{{ url('profile/settings')->addParams(['tab' => $tab['path']]) }}"
                                    class="user-settings__nav-item @if ($tab['path'] === $activePath) active @endif"
                                    hx-target="#tab-content" hx-swap="outerHTML"
                                    hx-select="unset" hx-disinherit="*" yoyo:ignore data-tab-path="{{ $tab['path'] }}"
                                    data-us-title="{{ __($tab['title']) }}" data-us-desc="{{ $tab['description'] }}"
                                    role="button" tabindex="0"
                                    @if ($tab['path'] === $activePath) aria-current="page" @endif>
                                    @if ($tab['icon'])
                                        <span class="user-settings__nav-icon"><x-icon path="{{ $tab['icon'] }}" /></span>
                                    @endif
                                    <span class="user-settings__nav-label">{!! __($tab['title']) !!}</span>
                                    <x-icon path="sl.linear.alt-arrow-right" class="user-settings__nav-chevron" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </nav>
    </aside>

    <div class="user-settings__main">
        @include('flute::partials.profile-tabs.settings-card', [
            'activePath' => $activePath,
            'activeTab' => $activeTab,
            'activeTabContent' => $activeTabContent,
        ])
    </div>
</div>
