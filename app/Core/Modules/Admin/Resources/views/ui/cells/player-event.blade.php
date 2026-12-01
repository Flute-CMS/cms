@php
    /** @var array $row */
    $tone = in_array($row['tone'] ?? '', ['danger', 'warning', 'success'], true) ? $row['tone'] : 'muted';
    $description = trim((string) ($row['description'] ?? ''));
@endphp
<span class="player-event">
    <span class="flute-dot flute-dot--{{ $tone }}"></span>
    @if(!empty($row['icon']))<x-icon :path="$row['icon']" class="player-event__icon" />@endif
    <span class="player-event__text">
        <span class="player-event__title">{{ $row['title'] ?? '' }}</span>
        @if($description !== '')
            <span class="player-event__description">{{ $description }}</span>
        @endif
    </span>
</span>
