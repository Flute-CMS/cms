@props(['placement' => 'top', 'live' => 'polite'])
@php($placement = in_array((string) $placement, ['bottom', 'bottom-start', 'bottom-end', 'top', 'top-start', 'top-end'], true) ? (string) $placement : 'top')
<div {{ $attributes->merge(['class' => 'toast-region toast-region--' . $placement, 'aria-live' => $live, 'aria-atomic' => 'false', 'data-toast-region' => $placement]) }}>{{ $slot }}</div>
