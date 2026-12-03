@props([
    'orientation' => 'vertical',
    'hideScrollbar' => false,
])

@php
    $orientation = $orientation === 'horizontal' ? 'horizontal' : 'vertical';
    // `--fade` is inert until a scroll observer sets [data-*-scroll]; keep class so it lights up when wired.
    $classes = trim(implode(' ', array_filter([
        'scroll-shadow',
        'scroll-shadow--' . $orientation,
        'scroll-shadow--fade',
        filter_var($hideScrollbar, FILTER_VALIDATE_BOOLEAN) ? 'scroll-shadow--hide-scrollbar' : null,
    ])));
@endphp

<div {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</div>
