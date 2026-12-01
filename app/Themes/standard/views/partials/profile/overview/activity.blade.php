@php
    // Keyword in the action name → [icon, i18n type key]. First match wins.
    $kinds = [
        'topup' => ['sl.linear.wallet', 'topup'],
        'password_reset' => ['sl.linear.key', 'password_reset'],
        'password' => ['sl.linear.key', 'password_changed'],
        'two_factor_enabled' => ['sl.linear.shield-check', 'two_factor_enabled'],
        'two_factor_disabled' => ['sl.linear.shield-cross', 'two_factor_disabled'],
        'sessions_cleared' => ['sl.linear.logout-2', 'sessions_cleared'],
        'session_terminated' => ['sl.linear.logout-2', 'session_terminated'],
        'unblocked' => ['sl.linear.lock-unlocked', 'unblocked'],
        'blocked' => ['sl.linear.forbidden-circle', 'blocked'],
        'privacy_updated' => ['sl.linear.eye-closed', 'privacy_updated'],
        'export_requested' => ['sl.linear.download-minimalistic', 'export_requested'],
        'export_completed' => ['sl.linear.download-minimalistic', 'export_completed'],
        'erase_requested' => ['sl.linear.trash-bin-minimalistic', 'erase_requested'],
        'erase_completed' => ['sl.linear.trash-bin-minimalistic', 'erase_completed'],
        'account_updated' => ['sl.linear.user-id', 'account_updated'],
        'user_updated' => ['sl.linear.user-id', 'account_updated'],
        'profile_updated' => ['sl.linear.user-circle', 'profile_updated'],
        'auth.registered' => ['sl.linear.user-plus', 'registered'],
        'user_roles_changed' => ['sl.linear.shield-check', 'roles_changed'],
        'login' => ['sl.linear.login-2', 'login'],
        'purchase' => ['sl.linear.bag-4', 'purchase'],
    ];
@endphp

@if (!sizeof($events))
    <div class="profile-empty">
        <x-icon path="sl.linear.history" aria-hidden="true" />
        <span>@t('profile.overview.activity.empty')</span>
        <small>@t('profile.overview.activity.empty_hint')</small>
    </div>
@else
    <ul class="profile-list">
        @foreach ($events as $event)
            @php
                [$icon, $type] = collect($kinds)->first(fn($v, $k) => str_contains($event['action'], $k)) ?? ['tb.outline.point', null];
                $label = $type ? __('profile.overview.activity.types.' . $type) : ucfirst(str_replace(['_', '.'], ' ', \Illuminate\Support\Str::afterLast($event['action'], '.')));
                $at = $event['at'] ? carbon($event['at']) : null;
            @endphp
            <li class="profile-list__row">
                <span class="profile-list__logo profile-list__logo--icon">
                    <x-icon path="{{ $icon }}" aria-hidden="true" />
                </span>
                <span class="profile-list__main">
                    <span class="profile-list__title">
                        {{ $label }}
                        @if (($event['count'] ?? 1) > 1)
                            <span class="profile-chip">×{{ $event['count'] }}</span>
                        @endif
                    </span>
                    @if ($event['text'])
                        <span class="profile-list__meta"><span>{{ $event['text'] }}</span></span>
                    @endif
                </span>
                @if ($at)
                    <span class="profile-list__side">
                        <time class="profile-list__time" datetime="{{ $at->toISOString() }}" data-tooltip="{{ $at->format('d.m.Y H:i') }}">{{ $at->diffForHumans() }}</time>
                    </span>
                @endif
            </li>
        @endforeach
    </ul>
@endif
