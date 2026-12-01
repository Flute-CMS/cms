@props([
    'type' => 'default',
    'variant' => 'secondary',
    'size' => 'medium',
    'icon' => null,
    'soft' => false,
    'placement' => null,
    'max' => null,
])

@php
    // Colour and variant classes must be combined: `badge--primary` and `badge--soft` are empty rules alone.
    $colorMap = [
        'accent' => 'accent',
        'info' => 'accent',
        'success' => 'success',
        'warning' => 'warning',
        'error' => 'danger',
        'danger' => 'danger',
        'secondary' => 'default',
        'surface' => 'default',
        'primary' => 'default',
        'default' => 'default',
    ];
    $color = $colorMap[(string) $type] ?? 'default';

    $variantMod = in_array((string) $variant, ['primary', 'secondary', 'soft'], true) ? (string) $variant : 'secondary';
    $variantMod = filter_var($soft, FILTER_VALIDATE_BOOLEAN) ? 'soft' : $variantMod;

    $sizeMap = [
        'tiny' => 'sm', 'small' => 'sm', 'sm' => 'sm',
        'medium' => '', 'md' => '',
        'large' => 'lg', 'lg' => 'lg',
    ];
    $sizeMod = $sizeMap[(string) $size] ?? '';

    // Placed badges are position:absolute and must sit inside <x-badge-anchor>.
    $placements = ['top-right', 'top-left', 'bottom-right', 'bottom-left'];
    $placementMod = in_array((string) $placement, $placements, true) ? (string) $placement : '';

    $classes = trim(implode(' ', array_filter([
        'badge',
        'badge--' . $variantMod,
        'badge--' . $color,
        $sizeMod ? 'badge--' . $sizeMod : null,
        $placementMod ? 'badge--' . $placementMod : null,
    ])));

    // Content-less badges stay a bare dot (no label span), so min-width keeps a circle over the anchor.
    $content = trim((string) $slot);
    if ($max !== null && is_numeric($content) && (int) $content > (int) $max) {
        $content = ((int) $max) . '+';
    }
@endphp

<span {{ $attributes->merge(['class' => $classes]) }}>
    @if ($icon)
        <x-icon :path="$icon" />
    @endif
    @if ($content !== '')
        <span class="badge__label">{{ $content }}</span>
    @endif
</span>
