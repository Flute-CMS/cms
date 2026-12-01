@php($row = $row ?? [])
@if(!empty($row['actorId']))
    @include('admin::ui.cells.player-identity', ['row' => [
        'id' => $row['actorId'],
        'url' => url(route('admin.players.user', ['user' => $row['actorId']])),
        'name' => $row['actorName'] ?? '',
        'avatar' => $row['actorAvatar'] ?? null,
        'subtitle' => !empty($row['actorLogin']) ? '@' . $row['actorLogin'] : null,
    ]])
@else
    <span class="flute-user-cell">
        <span class="flute-user-cell__avatar flute-user-cell__avatar--placeholder">
            <x-icon path="sl.linear.settings" />
        </span>
        <span class="flute-user-cell__meta">
            <span class="flute-user-cell__name">{{ $row['actorName'] ?? __('admin-journal.system') }}</span>
        </span>
    </span>
@endif
