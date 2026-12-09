{{-- Tabs that report a count (ProfileTab::getBadge) show here as links; no module names in core. --}}
@php
    $created = carbon($user->createdAt);
    $facts = [
        [
            'label' => __('profile.overview.on_site'),
            // "3 months", "2 hours" — never a bare "0 days" for a fresh account.
            'value' => $created->diffForHumans(null, true),
        ],
        [
            'label' => __('profile.overview.registered'),
            'value' => $created->format('d.m.Y'),
        ],
        [
            'label' => __($user->isOnline() ? 'profile.overview.status' : 'profile.overview.last_seen'),
            'value' => $user->isOnline() ? __('def.online') : $user->getLastLoggedPhrase(),
            'online' => $user->isOnline(),
        ],
    ];
    if (user()->isLoggedIn() && user()->id === $user->id && payments()->isTopUpAvailable()) {
        $facts[] = [
            'label' => __('def.balance'),
            'value' => number_format((float) $user->balance, 0, '.', ' ') . ' ' . config('lk.currency_view'),
            'topup' => true,
        ];
    }
    foreach (app(\Flute\Core\Modules\Profile\Services\ProfileTabService::class)->getTabs($user) as $tab) {
        if (($tab['badge'] ?? null) !== null) {
            $facts[] = [
                'label' => __($tab['title']),
                'value' => $tab['badge'],
                'href' => url('profile/' . $user->getUrl())->addParams(['tab' => $tab['path']]),
            ];
        }
    }
@endphp

<div class="profile-stats-wrap">
    <div @class(['profile-stats', 'is-four' => count($facts) === 4])>
        @foreach ($facts as $fact)
            @if (!empty($fact['topup']))
                <x-topup class="profile-stats__item profile-stats__item--link">
                    @include('flute::partials.profile.overview.stat-item', ['fact' => $fact])
                </x-topup>
            @elseif (!empty($fact['href']))
                <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" class="profile-stats__item profile-stats__item--link" href="{{ $fact['href'] }}">
                    @include('flute::partials.profile.overview.stat-item', ['fact' => $fact])
                </a>
            @else
                <div class="profile-stats__item">
                    @include('flute::partials.profile.overview.stat-item', ['fact' => $fact])
                </div>
            @endif
        @endforeach
    </div>
</div>
