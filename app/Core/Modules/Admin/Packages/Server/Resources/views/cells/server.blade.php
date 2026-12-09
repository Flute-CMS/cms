@php
    /** @var array<string, mixed> $row */
    $enabled = !empty($row['enabled']);
    $state = !$enabled ? 'muted' : (!empty($row['online']) ? 'success' : 'danger');
    $stateLabel = !$enabled
        ? __('admin-server.status.inactive')
        : (!empty($row['online']) ? __('admin-server.status.online_short') : __('admin-server.status.offline_short'));
@endphp
<div class="flute-identity">
    <span class="flute-identity__body">
        <span class="flute-identity__name">
            <span class="flute-dot flute-dot--{{ $state }}" role="img" aria-label="{{ $stateLabel }}" data-tooltip="{{ $stateLabel }}"></span>
            {{ $row['name'] ?? '' }}
        </span>
        <span class="flute-identity__meta">
            @if($state !== 'success')<span class="sv-row-state sv-row-state--{{ $state }}">{{ $stateLabel }}</span> · @endif
            @if(!empty($row['game'])){{ $row['game'] }} · @endif{{ $row['endpoint'] ?? '' }}@if(!empty($row['map'])) · {{ $row['map'] }}@endif
        </span>
    </span>
</div>
