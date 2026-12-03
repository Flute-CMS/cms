@extends('flute::layouts.app')

@section('title')
    {{ __('def.profile') . " - {$user->name}" }}
@endsection

@push('content')
    {!! section_zone('profile.above') !!}
    <div class="container">
        <article class="profile" data-profile-id="{{ $user->id }}" itemscope itemtype="https://schema.org/Person">
            @php
                $profileTheme = $user->getProfileTheme();
                $profileColorVariants = $user->getProfileColorVariants();
            @endphp
            @if ($profileTheme)
                <style>
                    :root[data-theme="dark"] .profile[data-profile-id="{{ $user->id }}"]{
                        --profile-theme-name:{{ $profileTheme['name']['dark'] }};
                        --profile-theme-surface:{{ $profileTheme['surface']['dark'] }};
                        --profile-theme-surface2:{{ $profileTheme['surface2']['dark'] }};
                    }
                    :root[data-theme="light"] .profile[data-profile-id="{{ $user->id }}"]{
                        --profile-theme-name:{{ $profileTheme['name']['light'] }};
                        --profile-theme-surface:{{ $profileTheme['surface']['light'] }};
                        --profile-theme-surface2:{{ $profileTheme['surface2']['light'] }};
                    }
                    .profile[data-profile-id="{{ $user->id }}"] .profile-card__name-row{color:var(--profile-theme-name)}
                </style>
            @elseif ($profileColorVariants)
                <style>
                    :root[data-theme="dark"] .profile[data-profile-id="{{ $user->id }}"] .profile-card__name-row{color:{{ $profileColorVariants['dark'] }}}
                    :root[data-theme="light"] .profile[data-profile-id="{{ $user->id }}"] .profile-card__name-row{color:{{ $profileColorVariants['light'] }}}
                </style>
            @endif

            @if (isset($sections['profile_banner_wrapper']))
                <div class="d-none">{!! $sections['profile_banner_wrapper'] !!}</div>
            @endif

            {{-- The tabs root is the two-column grid: card, then the tab strip under it on the left,
                 panels on the right; on phones they stack and the strip turns into a scrolling row. --}}
            <x-tabs name="profile-tabs" hx-push-url="true" prefetch="hover"
                class="profile__layout profile__tabs {{ $tabs->count() <= 1 ? 'profile__tabs--single' : '' }}"
                aria-label="{{ __('profile.profile_tabs') }}">
                <x-slot:before>
                    <aside class="profile__side" role="complementary">
                        @stack('profile_block_above_hero')
                        @if (isset($sections['profile_block_above_hero']))
                            <div class="profile__custom-block">{!! $sections['profile_block_above_hero'] !!}</div>
                        @endif

                        @include('flute::partials.profile.header', ['user' => $user, 'sections' => $sections ?? []])

                        @if (isset($sections['profile_sidebar']))
                            {!! $sections['profile_sidebar'] !!}
                        @endif
                        @stack('profile_sidebar')
                        @stack('profile_block_below_sidebar')
                        @if (isset($sections['profile_block_below_sidebar']))
                            <div class="profile__custom-block">{!! $sections['profile_block_below_sidebar'] !!}</div>
                        @endif
                    </aside>
                </x-slot:before>
                <x-slot:headings>
                    @php
                        // Ungrouped tabs (the overview) stay on top unlabelled; known groups follow in this order.
                        $groupOrder = ['game', 'progress', 'community', 'account'];
                        $tabGroups = $tabs->groupBy(static fn (array $tab) => $tab['group'] ?? '')
                            ->sortBy(static fn ($items, string $group) => $group === '' ? -1 : (array_search($group, $groupOrder, true) === false ? 99 : array_search($group, $groupOrder, true)));
                    @endphp
                    @foreach ($tabGroups as $group => $groupTabs)
                    @if ($group !== '' && $tabGroups->count() > 1)
                        @php($groupLabel = __('profile.tab_groups.' . $group))
                        <span class="profile__tab-group" role="presentation">{{ $groupLabel === 'profile.tab_groups.' . $group ? ucfirst($group) : $groupLabel }}</span>
                    @endif
                    @foreach ($groupTabs as $tab)
                        <x-tab-heading name="{{ $tab['path'] }}"
                            url="{{ url('profile/' . $user->getUrl())->addParams(['tab' => $tab['path']]) }}"
                            :badge="$tab['badge'] ?? null"
                            active="{{ $tab['path'] === $activePath }}"
                            aria-label="{{ __($tab['title']) }}">
                            @if ($tab['icon'])
                                <x-icon path="{{ $tab['icon'] }}" aria-hidden="true" />
                            @endif
                            {!! __($tab['title']) !!}
                        </x-tab-heading>
                    @endforeach
                    @endforeach
                </x-slot:headings>

                <section class="profile__content" role="main">
                    @include('flute::partials.profile.alerts', ['user' => $user, 'sections' => $sections ?? []])
                    @if ($tabs->count() === 0)
                        {{-- Every visitor gets an explanation; only an admin gets the how-to-fix. --}}
                        <x-empty-state class="profile__empty">
                            <x-icon path="sl.linear.widget" aria-hidden="true" />
                            <p class="profile__empty-title">@t('profile.no_tabs_title')</p>
                            <p class="profile__empty-text">
                                @if (user()->can('admin.boss'))
                                    {!! __('profile.no_profile_modules_info', [':link' => url('https://flute-cms.com/market')]) !!}
                                @else
                                    @t('profile.no_tabs_hint')
                                @endif
                            </p>
                        </x-empty-state>
                    @else
                        <x-tab-body>
                            @foreach ($tabs as $tab)
                                <x-tab-content name="{{ $tab['path'] }}" active="{{ $tab['path'] === $activePath }}"
                                    :data-tab-loaded="$tab['path'] === $activePath ? 'true' : null">
                                    @if (isset($sections['profile_tab_content_' . $tab['path']]))
                                        {!! $sections['profile_tab_content_' . $tab['path']] !!}
                                    @endif
                                    @if ($tab['path'] === $activePath)
                                        {!! $initialTabHtml ?? '' !!}
                                    @endif
                                </x-tab-content>
                            @endforeach
                        </x-tab-body>
                    @endif
                </section>
            </x-tabs>
        </article>
    </div>
    {!! section_zone('profile.below') !!}
@endpush
