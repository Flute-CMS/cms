{{-- Cards come from ProfileOverviewService::layout(). --}}
@php
    $overviewLayout = app(\Flute\Core\Modules\Profile\Services\ProfileOverviewService::class)->layout($user);
@endphp

<div class="profile-overview-page">
    @include('flute::partials.profile.overview.stats', ['user' => $user])

    @if (isset($sections['profile_overview']))
        <div class="profile-overview__group">{!! $sections['profile_overview'] !!}</div>
    @endif

    @if ($overviewLayout['cards']->isNotEmpty() || $overviewLayout['lazy'] !== [])
        <div class="profile-overview profile-overview--grid" id="ov-grid">
            @include('flute::partials.profile.overview.cards', ['cards' => $overviewLayout['cards'], 'settings' => $overviewLayout['settings'], 'skeletons' => $overviewLayout['skeletons'], 'user' => $user])
        </div>
    @endif

    {{-- Lazy cards load near the viewport; one skeleton row holds their place so nothing below moves. --}}
    @if ($overviewLayout['lazy'] !== [])
        <div id="ov-lazy" data-near data-no-prefetch
            hx-get="{{ url(route('profile.show', ['id' => $user->getUrl()]))->addParams(['tab' => 'overview', 'cards' => implode(',', $overviewLayout['lazy']), 'skeletons' => count($overviewLayout['skeletons'])]) }}"
            hx-trigger="near once" hx-target="#ov-grid" hx-swap="beforeend" hx-push-url="false"></div>
    @endif
</div>
