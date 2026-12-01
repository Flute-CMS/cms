@props([
    'type' => 'info',
    'icon' => null,
    'withClose' => true,
    'onlyBorders' => false,
])

@php
    $iconPath =
        $icon ??
        match ($type) {
            'success' => 'sl.linear.check-circle',
            'error' => 'sl.linear.close-circle',
            'warning' => 'sl.linear.danger-circle',
            'info' => 'sl.linear.info-circle',
            default => 'sl.linear.info-circle',
        };

    $borderClass = $onlyBorders ? 'border' : '';
@endphp

<div {{ $attributes->merge(['class' => "alert alert-{$type} {$borderClass}", 'role' => 'alert']) }}>
    <x-icon path="{{ $iconPath }}" class="alert-icon" />

    <div>
        {{ $slot }}
    </div>

    @if (filter_var($withClose, FILTER_VALIDATE_BOOLEAN))
        <button type="button" class="alert-close" aria-label="Close" data-hide-closest=".alert">
            <x-icon path="sl.linear.close-circle" />
        </button>
    @endif
</div>
