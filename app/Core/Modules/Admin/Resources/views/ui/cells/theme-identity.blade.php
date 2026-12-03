@php($row = $row ?? [])
<div class="flute-identity">
    <div class="flute-identity__body">
        <span class="flute-identity__name">
            {{ $row['name'] ?? $row['key'] ?? '' }}
            @if(!empty($row['isDefault']))
                <span class="flute-badge flute-badge--muted flute-badge--sm">{{ __('def.default') }}</span>
            @endif
        </span>
        <span class="flute-identity__meta text-muted">{{ $row['key'] ?? '' }}</span>
    </div>
</div>
