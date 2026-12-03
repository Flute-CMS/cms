@props([
    'type' => 'primary',
    'size' => 'medium',
    'disabled' => false,
    'withLoading' => false,
    'loading' => false,
    'isLink' => false,
    'submit' => false,
    'htmlType' => null,
    'href' => null,
    'swap' => false,
    'swapTarget' => '#main',
    'swapSwap' => 'outerHTML transition:true',
    'block' => false,
    'iconOnly' => false,
])

@php
    // Old theme `type` names → semantic kit variant (closest match).
    $variantMap = [
        'primary' => 'primary',
        'accent' => 'primary',
        'info' => 'primary',
        'success' => 'primary',
        'secondary' => 'secondary',
        'surface' => 'secondary',
        'cms' => 'secondary',
        'warning' => 'secondary',
        'tertiary' => 'tertiary',
        'ghost' => 'ghost',
        'error' => 'danger',
        'danger' => 'danger',
        'danger-soft' => 'danger-soft',
        'soft-danger' => 'danger-soft',
        'soft-error' => 'danger-soft',
    ];
    $t = (string) $type;
    $variant = match (true) {
        isset($variantMap[$t]) => $variantMap[$t],
        str_starts_with($t, 'outline') => 'outline',
        str_contains($t, 'danger') || str_contains($t, 'error') => 'danger',
        str_starts_with($t, 'soft') => 'secondary',
        default => 'primary',
    };

    $sizeMap = [
        'tiny' => 'sm', 'small' => 'sm', 'sm' => 'sm',
        'medium' => '', 'md' => '',
        'large' => 'lg', 'lg' => 'lg',
    ];
    $sizeMod = $sizeMap[(string) $size] ?? '';

    $slotText = trim(strip_tags((string) $slot));
    $isIconOnly = $iconOnly || $slotText === '';

    $classes = trim(implode(' ', array_filter([
        'button',
        'button--' . $variant,
        $sizeMod ? 'button--' . $sizeMod : null,
        $block ? 'button--full-width' : null,
        $isIconOnly ? 'button--icon-only' : null,
    ])));

    $isBusy = filter_var($loading, FILTER_VALIDATE_BOOLEAN);

    // `type` is the semantic variant; native HTML type is `htmlType` or derived from `submit`.
    $nativeType = in_array((string) $htmlType, ['button', 'submit', 'reset'], true)
        ? (string) $htmlType
        : ($submit ? 'submit' : 'button');
@endphp

@if ($isLink || (isset($href) && !empty($href)))
    <a data-slot="button" @if ($swap) hx-boost="true" hx-target="{{ $swapTarget }}" hx-swap="{{ $swapSwap }}" @endif
        {{ $attributes->merge(['class' => $classes, 'role' => $isLink ? 'button' : null, 'aria-disabled' => $disabled ? 'true' : 'false']) }}
        @if ($href) href="{!! e($href, false) !!}" @endif
        @if ($isBusy) data-pending="true" @endif
        @if ($withLoading) data-loading-own @endif
        @if ($disabled) tabindex="-1" aria-disabled="true" @endif>
        @if ($isBusy)<span data-slot="spinner">@include('ui::components.spinner', ['size' => 'sm', 'color' => 'current'])</span>@endif
        {{ $slot }}
    </a>
@else
    <button data-slot="button" {{ $attributes->merge(['class' => $classes]) }} type="{{ $nativeType }}"
        @disabled($disabled)
        @if ($isBusy) data-pending="true" @endif
        @if ($withLoading) data-loading-own @endif>
        @if ($isBusy)<span data-slot="spinner">@include('ui::components.spinner', ['size' => 'sm', 'color' => 'current'])</span>@endif
        {{ $slot }}
    </button>
@endif
