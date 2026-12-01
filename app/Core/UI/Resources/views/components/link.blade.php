@props([
    // `type` kept for source-compat with the old theme link (colour variants).
    // Kit ships a single link style, so `type` is accepted but has no visual effect.
    'type' => 'primary',
    'href' => null,
    'external' => false,
    'swap' => false,
    'swapTarget' => '#main',
    'swapSwap' => 'outerHTML transition:true',
])

<a @if ($href !== null) href="{!! e($href, false) !!}" @endif @if ($swap) hx-boost="true" hx-target="{{ $swapTarget }}" hx-swap="{{ $swapSwap }}" @endif @if (filter_var($external, FILTER_VALIDATE_BOOLEAN)) target="_blank" rel="noopener" @endif {{ $attributes->merge(['class' => 'link']) }}>
    {{ $slot }}@if (filter_var($external, FILTER_VALIDATE_BOOLEAN))<span class="link__icon" data-default-icon="true" aria-hidden="true"><x-icon path="sl.linear.square-arrow-right-up" /></span>@endif
</a>
