@php
    $roles = $user->getSortedRoles();
    $primaryRole = $user->getPrimaryRole();
    $roleColor = $primaryRole?->color ?? '#8e8e8e';
    $profileTheme = $user->getProfileTheme();
    $nameVariants = $profileTheme['name'] ?? $user->getProfileColorVariants() ?? ($primaryRole?->color ? \Flute\Core\Services\ProfileColorService::variants($roleColor) : null);
    $nameVars = $nameVariants ? '--dc-name-dark:' . $nameVariants['dark'] . ';--dc-name-light:' . $nameVariants['light'] : '';
    $themeStyle = $user->getProfileThemeStyle();
    $socialNetworks = $user->socialNetworks;
    $unhiddenSocialNetworks = [];
    foreach ($socialNetworks as $network) {
        if (((bool) $network->hidden !== true || user()->can('admin.users') || user()->can('admin.users.view')) && !empty($network->url)) {
            $unhiddenSocialNetworks[] = $network;
        }
    }
    $bannerUrl = $user->banner ? asset($user->banner) : null;
    $profileUrl = url('profile/' . $user->getUrl());
    $shownRoles = array_slice($roles, 0, 4);
    $extraRoles = count($roles) - count($shownRoles);
@endphp

@php
    $defaultAvatar = (string) config('profile.default_avatar', 'assets/img/no_avatar.webp');
    $autoSrc = $bannerUrl ?: (!empty($user->avatar) && $user->avatar !== $defaultAvatar ? $user->getAvatarUrl() : '');
@endphp
<div class="pf-host">
<div class="dc-card{{ $profileTheme ? ' dc-card--themed' : '' }}" data-profile-theme-user="{{ $user->id }}"
    @if (!$profileTheme) data-profile-auto="{{ $autoSrc }}" @endif
    style="--dc-role:{{ $roleColor }}{{ $themeStyle ? ';' . $themeStyle : '' }}">
    <div class="dc-card__banner">
        @if ($bannerUrl)
            <img src="{{ $bannerUrl }}" alt="" loading="lazy" decoding="async">
        @endif
    </div>

    @include('flute::partials.profile-effect', ['spec' => $user->getProfileEffectSpec(), 'class' => 'dc-card__effect'])

    <a href="{{ $profileUrl }}" hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true"
        class="dc-card__avatar" data-tooltip="{{ __('profile.view') }}">
        <x-avatar :src="$user->getAvatarUrl()" :frame="$user->getAvatarFrame()" alt="{{ $user->name }}" />
        <span class="dc-card__status {{ $user->isOnline() ? 'online' : '' }}"
            data-tooltip="{{ $user->isOnline() ? __('def.online') : __('def.offline') }}"></span>
    </a>

    <div class="dc-card__body">
        <div class="dc-card__name-row">
            <h4 class="dc-card__name" data-user-name="{{ $user->id }}" style="--dc-role:{{ $primaryRole?->color ? $roleColor : 'var(--text)' }};{{ $nameVars }}"><x-user-name :user="$user" :color="false" /></h4>
        </div>
        <div class="dc-card__nick">
            <span>{{ '@' . $user->getUrl() }}</span>
            @if ($user->approved)
                <span class="dc-badge" data-tooltip="{{ __('def.approved') }}"><x-icon path="sl.linear.verified-check" /></span>
            @endif
        </div>

        <div class="dc-card__presence">
            <span class="dot {{ $user->isOnline() ? 'online' : '' }}"></span>
            <span>{{ $user->isOnline() ? __('def.online') : $user->getLastLoggedPhrase() }}</span>
        </div>

        @if (count($shownRoles) > 0)
            <div class="dc-roles">
                @foreach ($shownRoles as $role)
                    <span class="dc-role">@if (filled($role->color))<span class="dc-role__dot" style="background:{{ $role->color }}"></span>@endif{{ $role->name }}</span>
                @endforeach
                @if ($extraRoles > 0)
                    <span class="dc-role dc-role--more">+{{ $extraRoles }}</span>
                @endif
            </div>
        @endif

        @if (isset($sections['user-card']))
            {!! $sections['user-card'] !!}
        @endif

        <x-card-lines :user="$user" class="dc-lines" />

        @if (sizeof($unhiddenSocialNetworks) > 0)
            <div class="dc-integrations">
                <div class="dc-integrations__title">{{ __('profile.social_networks') }}</div>
                <div class="dc-integrations__list">
                    @foreach ($unhiddenSocialNetworks as $network)
                        @php
                            $netKey = $network->socialNetwork?->key;
                            $netUrl = \Flute\Core\Support\UrlSupport::external((string) $network->url) ?? url((string) $network->url);
                            if ($netKey === 'Discord' && ! empty($network->value)) {
                                $netUrl = 'https://discord.com/users/' . $network->value;
                            }
                            $netLabel = $network->name ?: $netKey;
                        @endphp
                        <a href="{{ $netUrl }}" class="dc-integration" target="_blank" rel="noopener"
                            data-tooltip="{{ $netKey }}">
                            <span class="dc-integration__icon" aria-hidden="true">
                                <x-icon path="{{ $network->socialNetwork?->icon }}" />
                            </span>
                            <span class="dc-integration__name">{{ $netLabel }}</span>
                            <span class="dc-integration__go" aria-hidden="true">
                                <x-icon path="sl.linear.square-arrow-right-up" />
                            </span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        <x-user-actions :user="$user" icons class="dc-card__actions" />
        <div class="dc-card__foot">
            <x-button type="tertiary" size="small" class="dc-card__open" :href="$profileUrl" :swap="true">
                <x-icon path="sl.linear.user-circle" aria-hidden="true" />
                @t('profile.view')
            </x-button>
        </div>
    </div>
</div>
    @include('flute::partials.profile-frame', ['user' => $user])
</div>
