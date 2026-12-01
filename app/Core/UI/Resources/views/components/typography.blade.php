@props([
    'variant' => 'body',
    // override the rendered tag; defaults from the variant
    'as' => null,
    'weight' => null,
    'align' => null,
    'color' => null,
    'truncate' => false,
])

@php
    $variants = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'body', 'body-sm', 'body-xs', 'code'];
    $variant = in_array((string) $variant, $variants, true) ? (string) $variant : 'body';

    $tagMap = [
        'h1' => 'h1', 'h2' => 'h2', 'h3' => 'h3', 'h4' => 'h4', 'h5' => 'h5', 'h6' => 'h6',
        'body' => 'p', 'body-sm' => 'p', 'body-xs' => 'p', 'code' => 'code',
    ];
    $tag = $as ?: ($tagMap[$variant] ?? 'p');
    // whitelist the tag (dynamic tag name goes straight into markup)
    $tag = preg_match('/^[a-z][a-z0-9]*$/', (string) $tag) ? (string) $tag : 'p';

    $weightMod = in_array((string) $weight, ['normal', 'medium', 'semibold', 'bold'], true)
        ? 'typography--weight-' . $weight : '';
    $alignMod = in_array((string) $align, ['start', 'center', 'end', 'justify'], true)
        ? 'typography--align-' . $align : '';
    $colorMod = in_array((string) $color, ['default', 'muted'], true)
        ? 'typography--color-' . $color : '';

    $classes = trim(implode(' ', array_filter([
        'typography',
        'typography--' . $variant,
        $weightMod, $alignMod, $colorMod,
        filter_var($truncate, FILTER_VALIDATE_BOOLEAN) ? 'typography--truncate' : null,
    ])));
@endphp

<{{ $tag }} {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</{{ $tag }}>
