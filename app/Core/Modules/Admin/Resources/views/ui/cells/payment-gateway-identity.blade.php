@php($row = $row ?? [])
<div class="flute-user-cell">
    @if(!empty($row['image']))
        <img class="flute-user-cell__avatar" src="{{ url((string) $row['image']) }}" alt="" loading="lazy">
    @else
        <span class="flute-user-cell__avatar flute-user-cell__avatar--placeholder">
            <x-icon path="sl.linear.card" />
        </span>
    @endif
    <div class="flute-user-cell__meta">
        <span class="flute-user-cell__name">{{ $row['name'] ?? '' }}</span>
        @if(!empty($row['adapter']))
            <span class="flute-user-cell__login">{{ $row['adapter'] }}</span>
        @endif
    </div>
</div>
