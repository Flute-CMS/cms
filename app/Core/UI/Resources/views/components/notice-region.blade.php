@props(['placement' => 'bottom-end', 'live' => 'polite'])
@php($placement = in_array((string) $placement, ['bottom', 'bottom-start', 'bottom-end', 'top', 'top-start', 'top-end'], true) ? (string) $placement : 'bottom-end')
<div {{ $attributes->merge(['class' => 'notice-region notice-region--' . $placement, 'aria-live' => $live, 'aria-atomic' => 'false', 'data-notice-region' => $placement]) }}>{{ $slot }}</div>
