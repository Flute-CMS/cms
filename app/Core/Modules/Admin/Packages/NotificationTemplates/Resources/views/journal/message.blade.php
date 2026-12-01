@php($row = $row ?? [])
<div class="flute-titledesc">
    <span class="flute-titledesc__title">{{ $row['title'] }}</span>
    <span class="flute-titledesc__desc text-muted">{{ mb_strimwidth(strip_tags((string) $row['content']), 0, 90, '…') }}</span>
</div>
