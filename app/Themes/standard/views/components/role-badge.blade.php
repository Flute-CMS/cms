@props([
    'role',
    'mode' => 'auto',
    'size' => 'default',
    'until' => null,
])

@php
    $color = $role->color ?? '#8e8e8e';
    $hasIcon = !empty($role->icon);
    // Time-limited role (GrantService): "until 12.10" on hover.
    $untilText = $until ? __('profile.role_until', ['date' => $until->format('d.m.Y')]) : null;

    if ($mode === 'auto') {
        $mode = ($role->showIcon && $hasIcon) ? 'icon' : 'full';
    }
@endphp

@if ($mode === 'icon' && $hasIcon)
    <span {{ $attributes->merge(['class' => 'badge badge--soft role-badge role-badge--icon role-badge--' . $size]) }}
          style="--role-color: {{ $color }}"
          data-tooltip="{{ $role->name }}{{ $untilText ? ' · ' . $untilText : '' }}">
        <x-icon path="{{ $role->icon }}" />
    </span>
@elseif ($mode === 'dot')
    <span {{ $attributes->merge(['class' => 'badge badge--soft role-badge role-badge--dot']) }}
          style="--role-color: {{ $color }}"
          data-tooltip="{{ $role->name }}">
    </span>
@else
    <span {{ $attributes->merge(['class' => 'badge badge--soft role-badge role-badge--full role-badge--' . $size]) }}
          style="--role-color: {{ $color }}"
          @if ($untilText) data-tooltip="{{ $untilText }}" @endif>
        @if ($hasIcon)
            <x-icon path="{{ $role->icon }}" />
        @elseif (filled($role->color))
            {{-- A role without a colour of its own is plain text: no grey dot standing for nothing. --}}
            <span class="role-badge__swatch"></span>
        @endif
        <span class="role-badge__name">{{ $role->name }}</span>
    </span>
@endif
