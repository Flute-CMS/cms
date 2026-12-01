@props([
    'value' => 0,
    'min' => 0,
    'max' => 100,
    'variant' => null,
    'size' => null,
    'label' => null,
    'showValue' => false,
    'valueText' => null,
])

@php
    $min = (float) $min;
    $max = (float) $max;
    $span = ($max - $min) ?: 1;
    $pct = max(0.0, min(100.0, (((float) $value - $min) / $span) * 100));

    $variantMod = in_array((string) $variant, ['default', 'accent', 'success', 'warning', 'danger'], true)
        ? 'meter--' . $variant : '';
    $sizeMod = in_array((string) $size, ['sm', 'lg'], true) ? 'meter--' . $size : '';
    $classes = trim(implode(' ', array_filter(['meter', $variantMod, $sizeMod])));
@endphp

<div {{ $attributes->merge(['class' => $classes]) }} role="meter"
    aria-valuemin="{{ $min }}" aria-valuemax="{{ $max }}" aria-valuenow="{{ $value }}"
    @if ($valueText !== null && $valueText !== '') aria-valuetext="{{ $valueText }}" @endif>
    @if ($label)
        <span data-slot="label">{{ $label }}</span>
    @endif
    @if (filter_var($showValue, FILTER_VALIDATE_BOOLEAN))
        <span class="meter__output">{{ round($pct) }}%</span>
    @endif
    <div class="meter__track">
        <div class="meter__fill" style="--fill:{{ $pct }}%"></div>
    </div>
</div>
