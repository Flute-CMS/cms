@php($row = $row ?? [])
<div class="flute-titledesc">
    <span class="flute-titledesc__title">v{{ $row['version'] ?? '—' }}</span>
    @if(!empty($row['author']))
        <span class="flute-titledesc__desc text-muted">{{ $row['author'] }}</span>
    @endif
</div>
