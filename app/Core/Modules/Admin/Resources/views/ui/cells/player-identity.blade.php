@php($row = $row ?? [])
<a class="flute-user-cell flute-player-cell" href="{{ $row['url'] ?? url(route('admin.players.show', ['player' => ($row['id'] ?? 0)])) }}">
    <span class="flute-user-cell__avatar {{ empty($row['avatar']) ? 'flute-user-cell__avatar--placeholder' : '' }}">
        @if(!empty($row['avatar']))
            <img src="{{ $row['avatar'] }}" alt="" loading="lazy">
        @else
            {{ mb_strtoupper(mb_substr((string) ($row['name'] ?? '?'), 0, 1)) }}
        @endif
    </span>
    <div class="flute-user-cell__meta">
        <span class="flute-user-cell__name">
            {{ $row['name'] ?? '' }}
            @if(!empty($row['staff']))
                <span class="flute-player-cell__staff"><x-icon path="sl.linear.shield-check" />{{ __('admin-players.badge_staff') }}</span>
            @endif
        </span>
        @if(!empty($row['subtitle']))
            <span class="flute-player-cell__login">{{ $row['subtitle'] }}</span>
        @endif
    </div>
</a>
