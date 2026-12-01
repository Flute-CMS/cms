{{-- Without a chosen theme the card stays neutral: no auto-derived tint. --}}
@php
    $profileFrameUrl = $user->getAvatarFrame();
    $profileEffectUrl = $user->getProfileEffectUrl();
    $profileTheme = $user->getProfileTheme();
    $hasBanner = $user->banner && $user->banner !== config('profile.default_banner', 'assets/img/no_banner.webp');
    $profileRoles = $user->getSortedRoles();
    $roleExpiries = \Flute\Core\Services\GrantService::roleExpiries($user);
    $isSelf = user()->isLoggedIn() && user()->id === $user->id;
    $canManage = user()->isLoggedIn() && !$isSelf && user()->can('admin.users') && user()->can($user);
    $canSeeHidden = user()->isLoggedIn() && ($isSelf || user()->can('admin.users') || user()->can('admin.users.view'));
    $socials = collect($user->socialNetworks ?? [])->filter(fn($s) => !$s->hidden || $canSeeHidden);
    $cardClasses = array_filter([
        'profile-card',
        $profileTheme ? 'profile-card--themed' : null,
        $profileEffectUrl ? 'profile-card--effect' : null,
        $hasBanner || $profileTheme ? null : 'profile-card--bare',
        isset($sections['profile_frame_class']) ? 'profile__frame profile__frame--active' : null,
    ]);
    // Already visibility-filtered and severity-sorted by the controller.
    $statusAlerts = array_values(array_filter($statusBadges ?? [], fn($b) => $b->isAlert()));
    $statusChips = array_values(array_filter($statusBadges ?? [], fn($b) => !$b->isAlert()));
@endphp

<div class="pf-host">
<section class="{{ implode(' ', $cardClasses) }}" data-profile-theme-user="{{ $user->id }}" data-profile-plain
    style="{{ isset($sections['profile_frame_color']) ? '--frame-color:' . $sections['profile_frame_color'] . ';' : '' }}{{ $user->getProfileThemeStyle() }}">
    @if ($hasBanner || $profileTheme)
        <div class="profile-card__banner {{ $hasBanner ? '' : 'profile-card__banner--theme' }}" data-profile-banner>
            @if ($hasBanner)
                <img src="{{ url($user->banner) }}" alt="" loading="lazy" data-img-error="remove" />
            @endif
        </div>
    @endif

    <div class="profile-card__head">
        <div class="profile-card__avatar {{ $user->isOnline() ? 'is-online' : '' }} {{ $profileFrameUrl ? 'has-frame' : '' }}" data-shared="avatar">
            {{-- data-avatar-user lets profile-live.js repaint image + frame. --}}
            {!! $user->getAvatar(true, ['class' => 'profile-card__avatar-cos', 'alt' => __('profile.avatar_alt', ['name' => $user->name])]) !!}
        </div>
    </div>

    <div class="profile-card__body">
        <h1 class="profile-card__name" itemprop="name">
            <span class="profile-card__name-row">
                <span data-user-name="{{ $user->id }}"><x-user-name :user="$user" :color="false" /></span>
                @if (user()->isLoggedIn() && user()->can('admin.boss'))
                    <button type="button" class="verified-badge {{ $user->approved ? '' : 'verified-badge--ghosted' }}"
                        data-tooltip="{{ $user->approved ? __('profile.admin_actions.unapprove_user') : __('profile.admin_actions.approve_user') }}"
                        hx-flute-confirm="{{ $user->approved ? __('profile.admin_actions.unapprove_confirm') : __('profile.admin_actions.approve_confirm') }}"
                        hx-flute-confirm-type="{{ $user->approved ? 'warning' : 'success' }}"
                        hx-post="{{ url('api/profile/' . $user->id . '/toggle-approved') }}" hx-trigger="confirmed"
                        hx-swap="none"
                        data-success-reload="300">
                        <x-icon path="sl.linear.verified-check" />
                    </button>
                @elseif ($user->approved)
                    <span class="verified-badge" data-tooltip="{{ __('def.approved') }}">
                        <x-icon path="sl.linear.verified-check" />
                    </span>
                @endif

                @stack('profile_name_tag')
                @if (isset($sections['profile_name_tag']))
                    {!! $sections['profile_name_tag'] !!}
                @endif
            </span>
        </h1>

        @if ($user->login)
            <p class="profile-card__handle" itemprop="alternateName">{{ '@' . $user->login }}</p>
        @endif

        <p class="profile-card__status">
            @if ($user->isOnline())
                <span class="profile__status profile__status--online">{{ __('def.online') }}</span>
            @else
                <span class="profile__meta-item">
                    <x-icon path="sl.linear.clock-circle" aria-hidden="true" />{{ $user->getLastLoggedPhrase() }}
                </span>
            @endif
        </p>

        @if (sizeof($profileRoles) || isset($sections['profile_roles']) || $statusChips !== [])
            <div class="profile-card__tags profile__roles" itemprop="jobTitle" aria-label="{{ __('profile.status.label') }}">
                @foreach ($profileRoles as $role)
                    <x-role-badge :role="$role" mode="full" :until="$roleExpiries[$role->id] ?? null" />
                @endforeach
                @if (isset($sections['profile_roles']))
                    {!! $sections['profile_roles'] !!}
                @endif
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

        @stack('profile_description_top')
        @if (isset($sections['profile_description_top']))
            <div class="profile__description">{!! $sections['profile_description_top'] !!}</div>
        @endif

        @include('flute::partials.profile.header-actions', [
            'user' => $user,
            'isSelf' => $isSelf,
            'canManage' => $canManage,
            'sections' => $sections ?? [],
        ])

        @if ($socials->isNotEmpty())
            {{-- A tag without a URL copies on click. --}}
            <ul class="profile__socials" aria-label="{{ __('profile.social_networks') }}">
                @foreach ($socials as $social)
                    @php
                        $network = $social->socialNetwork?->key ?? '';
                        $handle = $social->name ?: $social->value;
                        $tip = trim($network . ': ' . $handle, ': ');
                        $socialUrl = $network === 'Discord' || !\Flute\Core\Support\UrlSupport::isHref((string) $social->url) ? null : $social->url;
                    @endphp
                    <li>
                        @if ($socialUrl)
                            <a href="{{ $socialUrl }}" target="_blank" rel="noopener nofollow" class="profile__social"
                                data-tooltip="{{ $tip }}" aria-label="{{ __('profile.visit_social', ['network' => $tip]) }}">
                                <x-icon path="{{ $social->socialNetwork?->icon }}" aria-hidden="true" />
                            </a>
                        @else
                            <button type="button" class="profile__social" data-copy="{{ $handle }}"
                                data-tooltip="{{ $tip }}" aria-label="{{ __('def.copy') }}: {{ $tip }}">
                                <x-icon path="{{ $social->socialNetwork?->icon }}" aria-hidden="true" />
                            </button>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @stack('profile_hero_button')
        @if (isset($sections['profile_hero_button']))
            <div class="profile__hero-extra">{!! $sections['profile_hero_button'] !!}</div>
        @endif

        @stack('profile_description_bottom')
        @if (isset($sections['profile_description_bottom']))
            <div class="profile__description">{!! $sections['profile_description_bottom'] !!}</div>
        @endif

        @if (isset($sections['profile_hero_info']))
            {!! $sections['profile_hero_info'] !!}
        @endif
    </div>

    @include('flute::partials.profile-effect', ['spec' => $user->getProfileEffectSpec(), 'class' => 'profile-card__effect'])
</section>
    @include('flute::partials.profile-frame', ['user' => $user])
</div>
