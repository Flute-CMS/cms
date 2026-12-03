@php
    $bag        = is_array($value ?? null) ? $value : [];
    $enabled    = !empty($bag['enabled']);
    $customized = !empty($bag['customized']);
@endphp
<div class="flute-status-cell">
    @if($enabled)
        <span class="flute-badge flute-badge--success">
            <x-icon path="sl.linear.check-circle" />
            {{ __('admin-notifications.status.active') }}
        </span>
    @else
        <span class="flute-badge flute-badge--muted">
            <x-icon path="sl.linear.close-circle" />
            {{ __('admin-notifications.status.inactive') }}
        </span>
    @endif
    @if($customized)
        <span class="flute-badge flute-badge--primary">{{ __('admin-notifications.customized') }}</span>
    @endif
</div>
