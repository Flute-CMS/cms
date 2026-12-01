@php
    $title = trim((string) ($row['title'] ?? ''));
    $icon  = trim((string) ($row['icon'] ?? ''));
    $href  = trim((string) ($row['url'] ?? ''));
    $depth = (int) ($row['depth'] ?? 0);
@endphp
<div class="flute-identity" @if($depth > 0) style="padding-left: {{ $depth * 1.25 }}rem" @endif>
    <span class="flute-identity__avatar flute-identity__avatar--icon">
        @if($icon)
            <x-icon :path="$icon" />
        @else
            <x-icon path="sl.linear.link" />
        @endif
    </span>
    <span class="flute-identity__meta">
        <span class="flute-identity__name">{{ $title !== '' ? $title : '—' }}</span>
        @if($href !== '')
            <span class="flute-identity__sub text-muted">{{ $href }}</span>
        @endif
    </span>
</div>
