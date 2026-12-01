@php
    $themePref = cookie()->has('theme') ? (string) cookie()->get('theme') : 'system';
    $themes = [
        'system' => ['sl.linear.monitor', __('profile.edit.main.profile_theme.fields.system.label')],
        'light' => ['sl.linear.sun', __('profile.edit.main.profile_theme.fields.light.label')],
        'dark' => ['sl.linear.moon', __('profile.edit.main.profile_theme.fields.dark.label')],
    ];
@endphp
<div class="sidebar-nav__theme" role="group" aria-label="{{ __('def.change_theme') }}" hx-boost="false">
    @foreach ($themes as $theme => [$icon, $label])
        <button type="button" class="sidebar-nav__theme-btn{{ $themePref === $theme ? ' active' : '' }}"
            data-theme-set="{{ $theme }}" aria-label="{{ $label }}" data-tooltip="{{ $label }}" data-tooltip-placement="top"
            aria-current="{{ $themePref === $theme ? 'true' : 'false' }}">
            <x-icon path="{{ $icon }}" aria-hidden="true" />
        </button>
    @endforeach
</div>
