@php
    $key = (string) ($value ?? '');
    $fingerprint = $key === ''
        ? ''
        : (strlen($key) <= 12
            ? str_repeat('•', strlen($key))
            : substr($key, 0, 6) . str_repeat('•', 6) . substr($key, -4));
@endphp
@if($fingerprint === '')
    <span class="text-muted">—</span>
@else
    <span class="flute-key-cell">
        <x-icon path="sl.linear.key" class="flute-key-cell__icon" />
        <code class="flute-key-cell__value">{{ $fingerprint }}</code>
    </span>
@endif
