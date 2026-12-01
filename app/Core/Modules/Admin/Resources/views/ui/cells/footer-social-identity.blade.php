@php
    $name = trim((string) ($row['name'] ?? ''));
    $icon = trim((string) ($row['icon'] ?? ''));
@endphp
<div class="flute-identity">
    <span class="flute-identity__avatar flute-identity__avatar--icon">
        @if($icon)
            <x-icon :path="$icon" />
        @else
            <x-icon path="sl.linear.share" />
        @endif
    </span>
    <span class="flute-identity__meta">
        <span class="flute-identity__name">{{ $name !== '' ? $name : '—' }}</span>
    </span>
</div>
