@php
    $row = $row ?? [];
    $value = (string) $value;
    $isUuid = preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $value) === 1;
@endphp
@if(!empty($row['player_url']))
    <a class="flute-table__clip" href="{{ $row['player_url'] }}" title="{{ $value }}">{{ $value }}</a>
@elseif($isUuid)
    <span class="text-muted" title="{{ $value }}">{{ __('admin-server.connect.player_unknown') }}</span>
@else
    <span class="flute-table__clip" title="{{ $value }}">{{ $value !== '' ? $value : '—' }}</span>
@endif
