@php($row = $row ?? [])
<div class="flute-user-cell">
    <span class="flute-user-cell__avatar flute-user-cell__avatar--placeholder">
        <x-icon :path="$row['icon'] ?? 'sl.linear.global'" />
    </span>
    <div class="flute-user-cell__meta">
        <span class="flute-user-cell__name">{{ $row['key'] ?? '' }}</span>
        <span class="flute-user-cell__login">{{ '#' . ($row['id'] ?? '') }}</span>
    </div>
</div>
