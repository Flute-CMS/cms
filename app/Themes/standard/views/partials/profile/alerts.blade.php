@php
    $isSelf = user()->isLoggedIn() && user()->id === $user->id;
    $blockInfo = $user->isBlocked() ? $user->getBlockInfo() : null;
@endphp

<div class="profile__alerts">
    @if ($blockInfo)
        <x-alert type="danger" withClose="false" icon="sl.linear.forbidden-circle">
            {{ $blockInfo['blockedUntil']
                ? __('profile.overview.banned_until', [':date' => carbon($blockInfo['blockedUntil'])->format('d.m.Y H:i')])
                : __('profile.overview.banned_forever') }}
            @if (!empty($blockInfo['reason']))
                {{ __('profile.overview.ban_reason', [':reason' => $blockInfo['reason']]) }}
            @endif
        </x-alert>
    @endif

    @if ($isSelf)
        @if (!$user->password && !config('auth.only_social'))
            <x-alert type="warning" withClose="false" hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true">
                {!! __('profile.protection_warning', [':link' => url('/profile/settings?tab=main#password-settings')]) !!}
            </x-alert>
        @endif
        @if (!$user->verified && config('auth.registration.confirm_email'))
            <x-alert type="warning" withClose="false" hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true">
                {!! __('profile.verification_warning', [':link' => url('/profile/settings')]) !!}
            </x-alert>
        @endif
    @endif

    @if ($user->hidden && user()->isLoggedIn())
        <x-alert type="info" withClose="false" icon="sl.linear.eye-closed">
            {{ $isSelf ? __('profile.hidden_warning') : __('profile.profile_hidden') }}
        </x-alert>
    @endif

    @stack('profile_alerts_wrapper')
    @if (isset($sections['profile_alerts_wrapper']))
        {!! $sections['profile_alerts_wrapper'] !!}
    @endif
</div>
