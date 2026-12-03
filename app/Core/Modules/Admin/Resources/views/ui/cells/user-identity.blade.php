@php($row = $row ?? [])
<div class="flute-user-cell">
    @if(!empty($row['avatar']))
        <img class="flute-user-cell__avatar" src="{{ url((string) $row['avatar']) }}" alt="" loading="lazy">
    @else
        <span class="flute-user-cell__avatar flute-user-cell__avatar--placeholder">{{ mb_strtoupper(mb_substr((string)($row['name'] ?? '?'), 0, 1)) }}</span>
    @endif
    <div class="flute-user-cell__meta">
        <span class="flute-user-cell__name">{{ $row['name'] ?? '' }}</span>
        @if(!empty($row['login']))
            <span class="flute-user-cell__login">{{ '@' . $row['login'] }}</span>
        @endif
    </div>
</div>
