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
                · <span class="flute-badge flute-badge--success" title="{{ __('admin-logs.labels.main') }}"><x-icon path="sl.linear.record-circle" /></span>
            @endif
        </span>
    </div>
</div>
