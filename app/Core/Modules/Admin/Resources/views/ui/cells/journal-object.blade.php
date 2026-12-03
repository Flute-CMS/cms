@php($row = $row ?? [])
@php($label = trim((string) ($row['objectLabel'] ?? '')))
@php($url = trim((string) ($row['objectUrl'] ?? '')))
@if($label === '')
    <span class="flute-cell-muted">&mdash;</span>
@elseif($url !== '')
    <a class="flute-jobj flute-jobj--link" href="{{ $url }}">
        <span class="flute-jobj__name">{{ $label }}</span>
        @if(!empty($row['objectId']))
            <span class="flute-jobj__id">{{ $row['objectId'] }}</span>
        @endif
        <x-icon path="sl.linear.arrow-right-up" />
    </a>
@else
    <span class="flute-jobj">
        <span class="flute-jobj__name">{{ $label }}</span>
        @if(!empty($row['objectId']))
            <span class="flute-jobj__id">{{ $row['objectId'] }}</span>
        @endif
    </span>
@endif
