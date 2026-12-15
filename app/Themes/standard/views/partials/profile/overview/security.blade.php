@php
    $twoFactorEnabled = $user->two_factor_confirmed_at !== null;
    $deviceCount = sizeof($user->userDevices ?? []);
    $balance = format_amount((float) ($user->balance ?? 0)) . ' ' . config('lk.currency_view');
@endphp

<div class="profile-overview__rows profile-overview__rows--split">
    <div class="profile-overview__row">
        <span class="profile-overview__row-label">@t('profile.overview.user_id')</span>
        <span class="profile-overview__row-value"><span class="profile-overview__row-val">{{ $user->id }}</span></span>
    </div>

    @if ($user->email)
        <div class="profile-overview__row">
            <span class="profile-overview__row-label">@t('profile.overview.email')</span>
            <span class="profile-overview__row-value">
                <span class="profile-overview__row-val" title="{{ $user->email }}">{{ $user->email }}</span>
                @if (config('auth.registration.confirm_email'))
                <span class="profile-overview__row-status {{ $user->verified ? 'is-ok' : 'is-warn' }}"
                    data-tooltip="{{ $user->verified ? __('profile.overview.email_verified') : __('profile.overview.email_unverified') }}"
                    aria-label="{{ $user->verified ? __('profile.overview.email_verified') : __('profile.overview.email_unverified') }}">
                    <x-icon path="{{ $user->verified ? 'sl.bold.check-circle' : 'sl.bold.danger-circle' }}" aria-hidden="true" />
                </span>
                @endif
            </span>
        </div>
    @endif

    <div class="profile-overview__row">
        <span class="profile-overview__row-label" data-tooltip="{{ __('profile.two_factor.title') }}">@t('profile.overview.two_factor_short')</span>
        <span class="profile-overview__row-value">
            <span class="profile-overview__row-dot {{ $twoFactorEnabled ? 'is-ok' : '' }}" aria-hidden="true"></span>
            <span class="profile-overview__row-val">
                {{ $twoFactorEnabled ? __('profile.two_factor.status_enabled') : __('profile.two_factor.status_disabled') }}
            </span>
        </span>
    </div>

    @if ($user->password_updated_at)
        <div class="profile-overview__row">
            <span class="profile-overview__row-label">@t('profile.overview.password_updated')</span>
            <span class="profile-overview__row-value">
                <span class="profile-overview__row-val">{{ carbon($user->password_updated_at)->diffForHumans() }}</span>
            </span>
        </div>
    @endif

    @if ($deviceCount)
        <div class="profile-overview__row">
            <span class="profile-overview__row-label">@t('profile.overview.devices')</span>
            <span class="profile-overview__row-value"><span class="profile-overview__row-val">{{ $deviceCount }}</span></span>
        </div>
    @endif

    <div class="profile-overview__row">
        <span class="profile-overview__row-label">@t('def.balance')</span>
        <span class="profile-overview__row-value">
            <span class="profile-overview__row-val" title="{{ $balance }}">{{ $balance }}</span>
        </span>
    </div>

    <div class="profile-overview__row">
        <span class="profile-overview__row-label">@t('profile.overview.visibility')</span>
        <span class="profile-overview__row-value">
            <span class="profile-overview__row-val">
                {{ $user->hidden ? __('profile.overview.visibility_hidden') : __('profile.overview.visibility_public') }}
            </span>
        </span>
    </div>
</div>
