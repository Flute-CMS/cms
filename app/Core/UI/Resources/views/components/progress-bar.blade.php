@props([
    'value' => null,
    'max' => 100,
    'variant' => null,
    'size' => null,
    'label' => null,
    'showValue' => false,
])

@php
    // No value => indeterminate (the vendor animates the fill; omit aria-valuenow).
    $max = (float) $max ?: 100;
    $pct = $value !== null ? max(0.0, min(100.0, ((float) $value / $max) * 100)) : null;

    $variantMod = in_array((string) $variant, ['default', 'accent', 'success', 'warning', 'danger'], true)
        ? 'progress-bar--' . $variant : '';
    $sizeMod = in_array((string) $size, ['sm', 'lg'], true) ? 'progress-bar--' . $size : '';
    $classes = trim(implode(' ', array_filter(['progress-bar', $variantMod, $sizeMod])));
@endphp

<div {{ $attributes->merge(['class' => $classes]) }} role="progressbar"
    aria-valuemin="0" aria-valuemax="{{ $max }}" @if ($value !== null) aria-valuenow="{{ $value }}" @endif>
    @if ($label)
        <span data-slot="label">{{ $label }}</span>
    @endif
    @if (filter_var($showValue, FILTER_VALIDATE_BOOLEAN) && $pct !== null)
        <span class="progress-bar__output">{{ round($pct) }}%</span>
    @endif
    <div class="progress-bar__track">
        <div class="progress-bar__fill" @if ($pct !== null) style="--fill:{{ $pct }}%" @endif></div>
    </div>
</div>
