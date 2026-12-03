@php
    /** Per-level breakdown chips. $row['levelCounts'] = [level => count]. */
    $counts = (is_array($row['levelCounts'] ?? null)) ? $row['levelCounts'] : [];
    $order = ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'];
    $tones = [
        'emergency' => 'danger', 'alert' => 'danger', 'critical' => 'danger', 'error' => 'danger',
        'warning' => 'warning', 'notice' => 'info', 'info' => 'info', 'debug' => 'muted',
    ];
@endphp
@if(empty($counts))
    <span class="text-muted">—</span>
@else
    <div class="flute-chips">
        @foreach($order as $lvl)
            @if(($counts[$lvl] ?? 0) > 0)
                @php $key = 'admin-logs.level_labels.' . $lvl; $label = __($key); @endphp
                <span class="flute-badge flute-badge--{{ $tones[$lvl] ?? 'muted' }}">
                    {{ ($label === $key ? ucfirst($lvl) : $label) }}: {{ $counts[$lvl] }}
                </span>
            @endif
        @endforeach
    </div>
@endif
