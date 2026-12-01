@php
    $u = user()->getCurrentUser();
    $primaryRole = $u->getPrimaryRole();
    $handle = $u->login ?: ($u->email ?: null);
    $canTopUp = payments()->isTopUpAvailable();
    $themePref = cookie()->has('theme') ? (string) cookie()->get('theme') : 'system';
    $themes = [
        'light' => ['sl.linear.sun', __('profile.edit.main.profile_theme.fields.light.label')],
        'dark' => ['sl.linear.moon', __('profile.edit.main.profile_theme.fields.dark.label')],
        'system' => ['sl.linear.monitor', __('profile.edit.main.profile_theme.fields.system.label')],
    ];
@endphp
    {{-- Account menu: who you are and your money → your activity → profile, settings and staff tools → sign out. --}}
    <div class="popover profile-dropdown" data-profile-dropdown aria-hidden="true" hx-boost="false">
        <div class="profile-dropdown__hero">
            <span class="profile-dropdown__hero-avatar">
                {!! $u->getAvatar(true, ['class' => 'profile-dropdown__hero-cos', 'size' => 36]) !!}
                <span class="profile-dropdown__hero-dot {{ $u->isOnline() ? 'is-online' : '' }}" aria-hidden="true"></span>
            </span>
            <span class="profile-dropdown__hero-meta">
                <span class="profile-dropdown__hero-name-row">
                    <span class="profile-dropdown__hero-name" data-user-name="{{ $u->id }}">{!! $u->getDisplayName(withColor: false) !!}</span>
                    @if ($u->approved)
                        <span class="verified-badge verified-badge--small">
                            <x-icon path="sl.linear.verified-check" />
                        </span>
                    @endif
                </span>
                @if ($handle || $primaryRole)
                    <span class="profile-dropdown__hero-sub">
                        {{ implode(' · ', array_filter([$handle ? '@' . $handle : null, $primaryRole?->name])) }}
                    </span>
                @endif
            </span>
            @stack('profile-dropdown-hero')
        </div>

        @php
            // Entries by order band: money and the game link (< 10), staff tools (< 50), the rest is the player's own activity.
            $menu = collect(app(\Flute\Core\Modules\Profile\UserCard::class)->menu($u));
            [$mine, $rest] = $menu->partition(static fn ($item) => $item->order < 10);
            [$tools, $activity] = $rest->partition(static fn ($item) => $item->order < 50);
            $profileOn = config('app.profile_enabled', true);
        @endphp
        <div class="profile-dropdown__menu" hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true">
            @if ($profileOn)
                <a href="{{ url('profile/' . $u->getUrl()) }}" class="profile-dropdown__menu-item">
                    <x-icon path="sl.linear.user-circle" class="profile-dropdown__menu-icon" aria-hidden="true" />
                    <span class="profile-dropdown__menu-label">@t('def.my_profile')</span>
                </a>
            @endif
            @include('flute::components.header.profile-menu-items', ['items' => $mine, 'canTopUp' => $canTopUp])
            @if ($profileOn && $canTopUp)
                <a href="{{ url('profile/settings?tab=payments') }}" class="profile-dropdown__menu-item">
                    <x-icon path="sl.linear.bill-list" class="profile-dropdown__menu-icon" aria-hidden="true" />
                    <span class="profile-dropdown__menu-label">@t('profile.edit.payments.invoices_title')</span>
                </a>
            @endif
        </div>

        @if ($activity->isNotEmpty())
            <div class="profile-dropdown__menu" hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true">
                @include('flute::components.header.profile-menu-items', ['items' => $activity, 'canTopUp' => $canTopUp])
            </div>
        @endif

        <div class="profile-dropdown__menu" hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true">
            @if ($profileOn)
                <button type="button" class="profile-dropdown__menu-item" data-modal-open="profile-editor-modal">
                    <x-icon path="sl.linear.pen" class="profile-dropdown__menu-icon" aria-hidden="true" />
                    <span class="profile-dropdown__menu-label">@t('profile.edit.shell.edit_profile')</span>
                </button>
                <button type="button" class="profile-dropdown__menu-item" data-modal-open="user-settings-modal">
                    <x-icon path="sl.linear.settings" class="profile-dropdown__menu-icon" aria-hidden="true" />
                    <span class="profile-dropdown__menu-label">@t('def.settings')</span>
                </button>
            @endif
            @include('flute::components.header.profile-menu-items', ['items' => $tools, 'canTopUp' => $canTopUp])
            @can('admin')
                <a href="{{ url('admin') }}" class="profile-dropdown__menu-item" hx-boost="false">
                    <x-icon path="sl.linear.shield-minimalistic" class="profile-dropdown__menu-icon" aria-hidden="true" />
                    <span class="profile-dropdown__menu-label">@t('def.admin_panel')</span>
                </a>
            @endcan
            @stack('profile-dropdown')
        </div>

        @if (config('app.change_theme') || trim($__env->yieldPushContent('profile-dropdown-footer')) !== '')
            <div class="profile-dropdown__menu">
                @if (config('app.change_theme'))
                    <div class="profile-dropdown__theme">
                        <span class="profile-dropdown__menu-label">@t('def.change_theme')</span>
                        <span class="profile-dropdown__segment" role="group" aria-label="{{ __('def.change_theme') }}">
                            @foreach ($themes as $mode => [$icon, $label])
                                <button type="button" class="profile-dropdown__segment-btn {{ $themePref === $mode ? 'active' : '' }}"
                                    data-theme-set="{{ $mode }}" aria-label="{{ $label }}" data-tooltip="{{ $label }}"
                                    aria-current="{{ $themePref === $mode ? 'true' : 'false' }}">
                                    <x-icon path="{{ $icon }}" aria-hidden="true" />
                                </button>
                            @endforeach
                        </span>
                    </div>
                @endif
                @stack('profile-dropdown-footer')
            </div>
        @endif

        <form action="{{ url('logout') }}" method="POST" hx-boost="false" class="profile-dropdown__menu profile-dropdown__logout">
            @csrf
            <button type="submit" class="profile-dropdown__menu-item profile-dropdown__menu-item--danger">
                <x-icon path="sl.linear.logout-2" class="profile-dropdown__menu-icon" aria-hidden="true" />
                <span class="profile-dropdown__menu-label">@t('def.logout')</span>
            </button>
        </form>
    </div>
