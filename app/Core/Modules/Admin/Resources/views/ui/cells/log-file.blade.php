@php
    $row = $row ?? [];
    $name = (string) ($row['name'] ?? '');
    $size = (string) ($row['size'] ?? '');
    $active = !empty($row['is_active']);
@endphp
<div class="flute-user-cell">
    <span class="flute-user-cell__avatar flute-user-cell__avatar--placeholder">
        <x-icon path="sl.linear.file-text" />
    </span>
    <div class="flute-user-cell__meta">
        <span class="flute-user-cell__name">{{ $name }}</span>
        <span class="flute-user-cell__login">
            {{ $size }}
            @if($active)
                · <span class="flute-badge flute-badge--success" data-tooltip="{{ __('admin-logs.labels.recent_hint') }}">{{ __('admin-logs.labels.recent') }}</span>
            @endif
        </span>
    </div>
</div>
