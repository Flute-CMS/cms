@php($fingerprint = (string) ($value ?? ''))
@if($fingerprint === '')
    <span class="text-muted">—</span>
@else
    <span class="flute-key-cell">
        <x-icon path="sl.linear.key" class="flute-key-cell__icon" />
        <code class="flute-key-cell__value">{{ $fingerprint }}</code>
    </span>
@endif
