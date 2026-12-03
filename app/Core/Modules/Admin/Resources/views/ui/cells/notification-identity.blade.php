@php
    $bag   = is_array($value ?? null) ? $value : [];
    $title = trim((string) ($bag['title'] ?? ''));
    $key   = trim((string) ($bag['key'] ?? ''));
    $icon  = trim((string) ($bag['icon'] ?? ''));
@endphp
<div class="flute-identity">
    <span class="flute-identity__avatar flute-identity__avatar--icon">
        @if($icon !== '')
            <x-icon :path="$icon" />
        @else
            <x-icon path="sl.linear.bell" />
        @endif
    </span>
    <span class="flute-identity__body">
        <span class="flute-identity__name">{{ $title !== '' ? transValue($title) : '—' }}</span>
        @if($key !== '')
            <span class="flute-identity__meta">{{ $key }}</span>
        @endif
    </span>
</div>
