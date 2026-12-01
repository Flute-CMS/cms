@php($status = $row['status'] ?? null)
@if(is_array($status))
    <span class="player-status player-status--{{ $status['tone'] }}">
        <span class="flute-dot flute-dot--{{ $status['tone'] }}"></span>
        {{ $status['label'] }}
    </span>
@endif
