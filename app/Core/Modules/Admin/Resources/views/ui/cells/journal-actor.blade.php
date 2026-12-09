@php($row = $row ?? [])
{{-- Only the name links to the player: a click elsewhere on the row opens the entry. --}}
<span class="flute-user-cell">
    @if(!empty($row['actorId']) && !empty($row['actorAvatar']))
        <span class="flute-user-cell__avatar"><img src="{{ $row['actorAvatar'] }}" alt="" loading="lazy"></span>
    @elseif(!empty($row['actorId']))
        <span class="flute-user-cell__avatar flute-user-cell__avatar--placeholder">{{ mb_strtoupper(mb_substr((string) ($row['actorName'] ?? '?'), 0, 1)) }}</span>
    @else
        <span class="flute-user-cell__avatar flute-user-cell__avatar--placeholder"><x-icon path="sl.linear.settings" /></span>
    @endif
    <span class="flute-user-cell__meta">
        @if(!empty($row['actorId']))
            <a class="flute-user-cell__name" href="{{ url(route('admin.players.user', ['user' => $row['actorId']])) }}">{{ $row['actorName'] ?? '' }}</a>
            @if(!empty($row['actorLogin']))
                <span class="flute-user-cell__login">{{ '@' . $row['actorLogin'] }}</span>
            @endif
        @else
            <span class="flute-user-cell__name">{{ $row['actorName'] ?? __('admin-journal.system') }}</span>
        @endif
    </span>
</span>
