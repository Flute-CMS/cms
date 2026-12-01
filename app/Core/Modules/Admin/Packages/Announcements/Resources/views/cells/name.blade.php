@php($row = $row ?? [])
<div class="flute-titledesc">
    <span class="flute-titledesc__title">{{ $row['name'] ?: __('admin-announcements.untitled') }}</span>
    <span class="flute-titledesc__desc text-muted">
        {{ __('admin-announcements.type.' . $row['type']) }}@if ($row['name'] !== $row['text'] && $row['text'] !== '') · {{ mb_strimwidth($row['text'], 0, 80, '…') }}@endif
    </span>
</div>
