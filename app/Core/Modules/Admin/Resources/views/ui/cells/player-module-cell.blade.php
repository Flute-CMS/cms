@if($value instanceof \Flute\Core\Players\Values\CellValue)
    <span class="player-status player-status--{{ $value->tone }}">
        @if($value->icon)<x-icon :path="$value->icon" />@else<span class="flute-dot flute-dot--{{ $value->tone }}"></span>@endif
        {{ $value->label }}
    </span>
@else
    <span class="player-cell-empty">—</span>
@endif
