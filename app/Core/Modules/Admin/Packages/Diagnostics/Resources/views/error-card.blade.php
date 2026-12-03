@php
    /** @var array<string, mixed> $row */
    $resolved = !empty($row['resolved']);
    $hot      = !empty($row['hot']);
    $state    = $resolved ? 'resolved' : ($hot ? 'hot' : 'idle');
    $status   = $resolved
        ? __('admin-diagnostics.card.resolved')
        : ($hot ? __('admin-diagnostics.card.active') : __('admin-diagnostics.card.open'));
@endphp
<div class="flute-err flute-err--{{ $state }}">
    <span class="flute-err__dot" data-tooltip="{{ $status }}">
        <span class="flute-err__status">{{ $status }}</span>
    </span>

    <div class="flute-err__body">
        <p class="flute-err__title">
            <b class="flute-err__type">{{ $row['exception'] ?? '' }}</b>
            <span class="flute-err__message">{{ $row['message'] ?? '' }}</span>
        </p>
        <span class="flute-err__where" title="{{ $row['location'] ?? '' }}">{{ $row['locationShort'] ?? ($row['location'] ?? '') }}</span>
    </div>

    <span class="flute-err__side">
        {{ trans_choice('admin-diagnostics.card.count', (int) ($row['count'] ?? 0), ['count' => (int) ($row['count'] ?? 0)]) }}
        · {{ $row['lastSeenAgo'] ?? '' }}
    </span>

    <span class="flute-err__go" aria-hidden="true"><x-icon path="sl.linear.alt-arrow-down" /></span>
</div>
