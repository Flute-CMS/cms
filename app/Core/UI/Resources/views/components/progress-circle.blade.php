@props([
    'value' => null,
    'max' => 100,
    'variant' => null,
    'size' => null,
    'label' => 'Progress',
])

@php
    // No value = indeterminate: the fill shows a fixed 25% arc (the vendor spins the track).
    $r = 14;
    $c = 2 * M_PI * $r;
    $max = (float) $max ?: 100;
    $pct = $value !== null ? max(0.0, min(100.0, ((float) $value / $max) * 100)) : 25.0;
    $offset = $c * (1 - $pct / 100);

    $variantMod = in_array((string) $variant, ['default', 'accent', 'success', 'warning', 'danger'], true)
        ? 'progress-circle--' . $variant : '';
    $sizeMod = in_array((string) $size, ['sm', 'lg'], true) ? 'progress-circle--' . $size : '';
    $classes = trim(implode(' ', array_filter(['progress-circle', $variantMod, $sizeMod])));
@endphp

<div {{ $attributes->merge(['class' => $classes]) }} role="progressbar" aria-label="{{ $label }}"
    aria-valuemin="0" aria-valuemax="{{ $max }}" @if ($value !== null) aria-valuenow="{{ $value }}" @endif>
    <svg class="progress-circle__track" viewBox="0 0 32 32" fill="none">
        <circle class="progress-circle__track-circle" cx="16" cy="16" r="{{ $r }}" stroke-width="3" />
        <circle class="progress-circle__fill-circle" cx="16" cy="16" r="{{ $r }}" stroke-width="3"
            stroke-linecap="round" stroke-dasharray="{{ round($c, 3) }}"
            stroke-dashoffset="{{ round($offset, 3) }}" transform="rotate(-90 16 16)" />
    </svg>
</div>
