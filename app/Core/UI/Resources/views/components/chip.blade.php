@props([
    'type' => 'default',
    'variant' => 'secondary',
    'size' => null,
    'soft' => false,
    'icon' => null,
])

@php
    // Colour and variant classes must be combined: a lone variant class is an empty rule.
    $colorMap = [
        'accent' => 'accent', 'info' => 'accent',
        'success' => 'success', 'warning' => 'warning',
        'error' => 'danger', 'danger' => 'danger',
        'secondary' => 'default', 'primary' => 'default', 'default' => 'default',
    ];
    $variants = ['primary', 'secondary', 'soft', 'tertiary'];
    $variant = (string) $variant;
    $type = (string) $type;

    // Back-compat: a colour name passed as `variant` becomes the colour axis.
    if ($type === 'default' && !in_array($variant, $variants, true) && isset($colorMap[$variant])) {
        $type = $variant;
        $variant = 'secondary';
    }

    $variantMod = in_array($variant, $variants, true) ? $variant : 'secondary';
    $variantMod = filter_var($soft, FILTER_VALIDATE_BOOLEAN) ? 'soft' : $variantMod;
    $color = $colorMap[$type] ?? 'default';
    $sizeMod = in_array((string) $size, ['sm', 'md', 'lg'], true) ? (string) $size : '';

    $classes = trim(implode(' ', array_filter([
        'chip',
        'chip--' . $variantMod,
        'chip--' . $color,
        $sizeMod ? 'chip--' . $sizeMod : null,
    ])));
@endphp

<span {{ $attributes->merge(['class' => $classes]) }}>
    @if ($icon)
        <x-icon :path="$icon" />
    @endif
    <span class="chip__label">{{ $slot }}</span>
</span>
