@php
    /** $value is the log level string. */
    $level = is_string($value ?? null) ? strtolower($value) : '';
    $tone = match ($level) {
        'emergency', 'alert', 'critical', 'error' => 'danger',
        'warning'                                  => 'warning',
        'notice', 'info'                           => 'info',
        'debug'                                    => 'muted',
        default                                    => 'muted',
    };
    $key = 'admin-logs.level_labels.' . $level;
    $label = $level === '' ? '—' : __($key);
@endphp
@if($level === '')
    <span class="text-muted">—</span>
@else
    <span class="flute-badge flute-badge--{{ $tone }}">{{ $label === $key ? ucfirst($level) : $label }}</span>
@endif
