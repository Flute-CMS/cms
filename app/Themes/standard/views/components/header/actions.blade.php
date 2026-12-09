@props([
    'showLanguageSelector' => true,
    'showThemeSwitcher' => true,
    'showNotifications' => true,
])
@auth
    <ul class="navbar__actions" aria-label="{{ __('def.user_actions') }}">
        @if (!config('app.maintenance_mode') || (config('app.maintenance_mode') && user()->can('admin.pages')))
            <li class="navbar__action-widgets" data-navbar-widget>
                @stack('navbar-actions')

                @if (isset($sections['navbar-actions']))
                    {!! $sections['navbar-actions'] !!}
                @endif
            </li>
        @endif
        @if ($showLanguageSelector)
            <x-header.language-selector placement="bottom-end" menu-id="navbar-langs" />
        @endif
        @if ($showThemeSwitcher)
            <x-header.theme-switcher />
        @endif
        <x-header.balance />
        @if ($showNotifications && config('app.notifications_enabled', true) && (!config('app.maintenance_mode') || (config('app.maintenance_mode') && user()->can('admin.pages'))))
            <x-header.notifications />
        @endif
        <x-header.profile />
    </ul>
@else
    <ul class="navbar__actions login" aria-label="{{ __('def.auth_actions') }}">
        @stack('navbar-actions-guest')

        @if (isset($sections['navbar-actions-guest']))
            {!! $sections['navbar-actions-guest'] !!}
        @endif

        @include('flute::partials.payments.guest-topup')

        @if ($showLanguageSelector)
            <x-header.language-selector placement="bottom-end" menu-id="navbar-langs" />
        @endif

        @include('flute::components.header.auth-buttons')
        <div class="navbar__separator"></div>
        @if ($showThemeSwitcher)
            <x-header.theme-switcher />
        @endif
    </ul>
@endauth
