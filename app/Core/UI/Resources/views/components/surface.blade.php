@props(['variant' => 'default'])
@php($variant = in_array((string) $variant, ['transparent', 'default', 'secondary', 'tertiary'], true) ? (string) $variant : 'default')
<div {{ $attributes->merge(['class' => 'surface surface--' . $variant]) }}>{{ $slot }}</div>
