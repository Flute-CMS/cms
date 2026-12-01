@php
    $state = (string) ($value ?? '');
    [$tone, $icon] = [
        'processed' => ['success', 'sl.linear.check-circle'],
        'processing' => ['warning', 'sl.linear.clock-circle'],
        'failed' => ['danger', 'sl.linear.danger-triangle'],
        'rejected' => ['danger', 'sl.linear.danger-square'],
    ][$state] ?? ['muted', 'sl.linear.minus-circle'];
@endphp
<span class="flute-badge flute-badge--{{ $tone }}">
    <x-icon :path="$icon" />
    {{ $row['stateLabel'] ?? __('admin-payment.events.states.' . $state) }}
</span>
