@extends('flute::layouts.app')

@section('title')
    {{ __('profile.player.title') . ' - ' . $name }}
@endsection

@push('content')
    @php
        $statusAlerts = array_values(array_filter($badges, fn($b) => $b->isAlert()));
        $statusChips = array_values(array_filter($badges, fn($b) => !$b->isAlert()));
    @endphp
    <div class="container">
        <article class="profile" data-player-id="{{ $player->id }}">
            <x-tabs name="player-tabs"
                class="profile__layout profile__tabs {{ count($tabs) <= 1 ? 'profile__tabs--single' : '' }}"
                aria-label="{{ __('profile.profile_tabs') }}">
                <x-slot:before>
                    <aside class="profile__side" role="complementary">
                        <section class="profile-card profile-card--bare">
                            <div class="profile-card__head">
                                <div class="profile-card__avatar">
                                    <x-avatar :alt="$name" :fallback="mb_strtoupper(mb_substr($name, 0, 1))" size="lg" />
                                </div>
                            </div>

                            <div class="profile-card__body">
                                <h1 class="profile-card__name">
                                    <span class="profile-card__name-row">{{ $name }}</span>
                                </h1>

                                <p class="profile-card__status">
                                    <span class="profile__meta-item">
                                        @if ($player->lastSeenAt)
                                            <x-icon path="sl.linear.clock-circle" aria-hidden="true" />{{ __('profile.player.last_seen', [':when' => carbon($player->lastSeenAt)->diffForHumans()]) }}
                                        @else
                                            {{ __('profile.player.no_account') }}
                                        @endif
                                    </span>
                                </p>

                                @if ($statusChips !== [])
                                    <div class="profile-card__tags profile__roles" aria-label="{{ __('profile.status.label') }}">
                                        @foreach ($statusChips as $badge)
                                            @include('flute::partials.profile.status-badge', ['badge' => $badge])
                                        @endforeach
                                    </div>
                                @endif

                                @if ($statusAlerts !== [])
                                    <div class="profile-status profile-status--alerts">
                                        @foreach ($statusAlerts as $badge)
                                            @include('flute::partials.profile.status-badge', ['badge' => $badge, 'strip' => true])
                                        @endforeach
                                    </div>
                                @endif

                                <x-card-lines :lines="$lines" />

                                <div class="profile-card__actions">
                                    @if ($staff)
                                        <x-button type="tertiary" size="small" class="profile-card__main-action" :href="url('admin/players/' . $player->id)">
                                            <x-icon path="sl.linear.pen" aria-hidden="true" />
                                            @t('profile.overview.admin.open_in_admin')
                                        </x-button>
                                    @endif
                                    <x-player-actions :player="$player" />
                                </div>
                            </div>
                        </section>
                    </aside>
                </x-slot:before>
                <x-slot:headings>
                    @foreach ($tabs as $key => $tab)
                        <x-tab-heading name="{{ $key }}" active="{{ $key === $activeTab }}">
                            @if ($tab['icon'] !== '')
                                <x-icon path="{{ $tab['icon'] }}" aria-hidden="true" />
                            @endif
                            {{ $tab['title'] }}
                        </x-tab-heading>
                    @endforeach
                </x-slot:headings>

                <section class="profile__content" role="main">
                    @if ($tabs === [])
                        <x-empty-state class="profile__empty">
                            <p class="profile__empty-title">@t('profile.player.empty_title')</p>
                            <p class="profile__empty-text">@t('profile.player.empty_text')</p>
                        </x-empty-state>
                    @else
                        <x-tab-body>
                            @foreach ($tabs as $key => $tab)
                                <x-tab-content name="{{ $key }}" active="{{ $key === $activeTab }}">
                                    {!! $tab['body'] !!}
                                </x-tab-content>
                            @endforeach
                        </x-tab-body>
                    @endif
                </section>
            </x-tabs>
        </article>
    </div>
@endpush
