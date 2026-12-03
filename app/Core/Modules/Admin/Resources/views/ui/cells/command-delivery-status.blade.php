@php
    $tone = match ($value) {
        'done' => 'success',
        'claimed' => 'warning',
        'failed', 'expired' => 'danger',
        default => 'muted',
    };
    $icon = match ($value) {
        'done' => 'sl.linear.check-circle',
        'claimed' => 'sl.linear.hourglass',
        'failed' => 'sl.linear.close-circle',
        'expired' => 'sl.linear.alarm-sleep',
        default => 'sl.linear.clock-circle',
    };
@endphp
<span class="flute-badge flute-badge--{{ $tone }}">
    <x-icon :path="$icon" />
    {{ __('admin-server.connect.status.' . $value) }}
</span>
