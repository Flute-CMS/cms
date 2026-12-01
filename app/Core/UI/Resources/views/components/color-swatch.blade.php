@props(['value' => '#000000', 'size' => 'md', 'shape' => 'circle', 'label' => null])
@php
    $raw = strtolower(trim((string) $value));
    $color = preg_match('/^#?[0-9a-f]{3}$/', $raw) ? '#' . implode('', array_map(fn ($c) => $c . $c, str_split(ltrim($raw, '#')))) : (preg_match('/^#?[0-9a-f]{6}$/', $raw) ? '#' . ltrim($raw, '#') : '#000000');
@endphp
<span {{ $attributes->merge(['class' => 'color-swatch color-swatch--' . $shape . ($size !== 'md' ? ' color-swatch--' . $size : '')]) }} style="--color-swatch-current:{{ $color }}" @if($label) role="img" aria-label="{{ $label }}" @endif></span>
