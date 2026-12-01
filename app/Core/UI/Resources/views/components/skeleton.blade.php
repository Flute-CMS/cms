@props([
    'animation' => 'pulse',
    'width' => null,
    'height' => null,
    'radius' => null,
])

@php
    $animMod = match ((string) $animation) {
        'shimmer' => 'skeleton--shimmer',
        'none' => '',
        default => 'skeleton--pulse',
    };
    $classes = trim('skeleton ' . $animMod);

    $style = implode(';', array_filter([
        $width !== null ? 'width:' . $width : null,
        $height !== null ? 'height:' . $height : null,
        $radius !== null ? 'border-radius:' . $radius : null,
    ])) ?: null;
@endphp

<div {{ $attributes->merge(['class' => $classes, 'style' => $style]) }} aria-hidden="true"></div>
