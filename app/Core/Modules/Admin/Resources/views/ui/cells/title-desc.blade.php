@php($row = $row ?? [])
<div class="flute-titledesc">
    <span class="flute-titledesc__title">{{ __((string) ($row['title'] ?? '')) }}</span>
    @if(!empty($row['desc']))
        <span class="flute-titledesc__desc text-muted">{{ __((string) $row['desc']) }}</span>
    @endif
</div>
