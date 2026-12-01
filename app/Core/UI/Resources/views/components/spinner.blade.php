@props([
    'size' => null,
    // current | accent | danger | success | warning. null = inherit text colour.
    'color' => null,
    'label' => 'Loading',
])

@php
    $sizeMod = in_array((string) $size, ['sm', 'lg', 'xl'], true) ? 'spinner--' . $size : '';
    $colorMod = in_array((string) $color, ['current', 'accent', 'danger', 'success', 'warning'], true)
        ? 'spinner--' . $color : '';

    $classes = trim(implode(' ', array_filter(['spinner', $sizeMod, $colorMod])));
@endphp

{{-- Vendor `.spinner` only rotates/tints; visible ring is this SVG. --}}
<span {{ $attributes->merge(['class' => $classes]) }} role="status" aria-label="{{ $label }}">
    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" style="width:100%;height:100%">
        <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.25" stroke-width="2.5" />
        <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
    </svg>
</span>
