@php
    /** @var array $row */
    // Most events are routine: only one that needs a look carries a dot.
    $tone = in_array($row['tone'] ?? '', ['danger', 'warning'], true) ? $row['tone'] : null;
    $description = trim((string) ($row['description'] ?? ''));
@endphp
<span class="player-event">
    @if($tone)<span class="flute-dot flute-dot--{{ $tone }}"></span>@endif
    @if(!empty($row['icon']))<x-icon :path="$row['icon']" class="player-event__icon" />@endif
    <span class="player-event__text">
        <span class="player-event__title">{{ $row['title'] ?? '' }}</span>
        @if($description !== '')
            <span class="player-event__description">{{ $description }}</span>
        @endif
    </span>
</span>
