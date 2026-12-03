@php($row = $row ?? [])
<div class="flute-titledesc">
    <span class="flute-titledesc__title">{{ __((string) ($row['name'] ?? $row['key'] ?? '')) }}</span>
    <span class="flute-titledesc__desc text-muted">
        @if(!empty($row['description']))
            {{ __((string) $row['description']) }}
        @else
            <code>{{ (string) ($row['key'] ?? '') }}</code>
        @endif
    </span>
</div>
