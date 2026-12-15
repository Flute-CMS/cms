@php
    $status = (string) ($value ?? 'never');
    [$tone, $icon] = match ($status) {
        'ok' => ['success', 'sl.linear.check-circle'],
        'failed' => ['danger', 'sl.linear.danger-triangle'],
        'running' => ['info', 'sl.linear.refresh'],
        'skipped' => ['warning', 'sl.linear.pause-circle'],
        default => ['muted', 'sl.linear.clock-circle'],
    };
@endphp
@if($status === 'never')
    <span class="text-muted">—</span>
@else
    <span class="flute-badge flute-badge--{{ $tone }}" @if(!empty($row['retry']) || !empty($row['error'])) data-tooltip="{{ $row['retry'] ?: $row['error'] }}" @endif>
        <x-icon :path="$icon" />
        {{ __('admin-diagnostics.scheduler.status.' . $status) }}
    </span>
@endif
