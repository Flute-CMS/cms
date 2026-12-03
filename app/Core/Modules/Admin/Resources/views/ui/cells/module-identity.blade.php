@php($row = $row ?? [])
<div class="flute-module-cell">
    @if(!empty($row['icon']))
        <img class="flute-module-cell__icon" src="{{ url((string) $row['icon']) }}" alt="" loading="lazy">
    @else
        <span class="flute-module-cell__icon flute-module-cell__icon--placeholder">{{ mb_strtoupper(mb_substr((string) ($row['name'] ?? '?'), 0, 1)) }}</span>
    @endif
    <div class="flute-module-cell__meta">
        <span class="flute-module-cell__name">{{ $row['name'] ?? ($row['slug'] ?? '') }}</span>
        @if(!empty($row['author']))
            <span class="flute-module-cell__author">{{ $row['author'] }}</span>
        @endif
        @if(!empty($row['shortDescription']))
            <span class="flute-module-cell__desc text-muted">{{ $row['shortDescription'] }}</span>
        @endif
    </div>
</div>
