@php
    $lastSeen = (string) ($row['lastSeenAt'] ?? '—');
    $registered = (string) ($row['createdAt'] ?? '');
@endphp
<div class="player-activity-cell">
    <span class="player-activity-cell__seen">{{ $lastSeen }}</span>
    @if($registered !== '')
        <span class="player-activity-cell__since">{{ __('admin-players.directory.registered_short', ['date' => $registered]) }}</span>
    @endif
</div>
