@php($tone = is_array($value ?? null) && in_array($value['tone'] ?? '', ['danger', 'warning', 'success'], true) ? $value['tone'] : 'muted')
@if(is_array($value ?? null))
    <span class="player-status player-status--{{ $tone }}">{{ $value['label'] ?? '' }}</span>
@endif
