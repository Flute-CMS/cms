@php($row = $row ?? [])
@php($detail = trim((string) ($row['eventDetail'] ?? '')))
<span class="flute-jev flute-jev--{{ $row['tone'] ?? 'muted' }}" title="{{ $row['action'] ?? '' }}">
    <span class="flute-jev__ic" aria-hidden="true">
        <x-icon :path="$row['eventIcon'] ?? 'sl.linear.pulse'" />
    </span>
    <span class="flute-jev__label">{{ $row['eventLabel'] ?? '' }}</span>
    @if($detail !== '')
        <span class="flute-jev__detail">{{ $detail }}</span>
    @endif
</span>
