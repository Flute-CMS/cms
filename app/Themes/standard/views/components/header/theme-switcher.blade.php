@props(['placement' => 'bottom-start'])
@if (config('app.change_theme') && theme_scheme() === null)
    @php
        $themePref = cookie()->has('theme') ? (string) cookie()->get('theme') : 'system';
        if (!in_array($themePref, ['light', 'dark', 'system'], true)) {
            $themePref = 'system';
        }
        $themeLabels = [
            'system' => __('profile.edit.main.profile_theme.fields.system.label'),
            'dark' => __('profile.edit.main.profile_theme.fields.dark.label'),
            'light' => __('profile.edit.main.profile_theme.fields.light.label'),
        ];
        $themeIcons = [
            'system' => 'sl.linear.monitor',
            'dark' => 'sl.linear.moon',
            'light' => 'sl.linear.sun',
        ];
    @endphp
    <li class="navbar__theme-switcher" hx-boost="false">
        <button type="button"
            id="theme-toggle"
            class="navbar__theme-trigger"
            data-dropdown-open="theme"
            data-theme-pref="{{ $themePref }}"
            aria-label="{{ __('def.change_theme') }}"
            aria-haspopup="true"
            aria-expanded="false">
            <x-icon path="sl.linear.monitor" class="system-icon" @style(['display: none;' => $themePref !== 'system']) aria-hidden="true" />
            <x-icon path="sl.linear.sun" class="sun-icon" @style(['display: none;' => $themePref !== 'light']) aria-hidden="true" />
            <x-icon path="sl.linear.moon" class="moon-icon" @style(['display: none;' => $themePref !== 'dark']) aria-hidden="true" />
            <span class="navbar__theme-name" data-theme-label>{{ $themeLabels[$themePref] }}</span>
        </button>
        <div class="navbar__themes"
            data-dropdown="theme"
            data-dropdown-placement="{{ $placement }}"
            aria-label="{{ __('def.change_theme') }}"
            role="menu">
            @foreach (['system', 'dark', 'light'] as $theme)
                <button type="button"
                    class="navbar__theme-option{{ $themePref === $theme ? ' active' : '' }}"
                    data-theme-set="{{ $theme }}"
                    role="menuitem"
                    aria-current="{{ $themePref === $theme ? 'true' : 'false' }}">
                    <x-icon path="{{ $themeIcons[$theme] }}" aria-hidden="true" />
                    <small>{{ $themeLabels[$theme] }}</small>
                </button>
            @endforeach
        </div>
    </li>
@endif
