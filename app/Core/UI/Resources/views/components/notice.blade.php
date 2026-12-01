@props([
    'variant' => null,
    'type' => null,
    'placement' => 'bottom-end',
    'name' => null,
    'persist' => 'cookie',
    'expires' => 365,
    'title' => null,
    'label' => null,
    'description' => null,
    'message' => null,
    'icon' => null,
    'dismissible' => true,
    'inline' => false,
    'hidden' => null,
])
@php
    $variant = (string) ($variant ?? $type ?? 'default');
    $variant = $variant === 'error' ? 'danger' : $variant;
    $variant = in_array($variant, ['default', 'accent', 'success', 'warning', 'danger'], true) ? $variant : 'default';
    $placement = in_array((string) $placement, ['bottom', 'bottom-start', 'bottom-end', 'top', 'top-start', 'top-end'], true) ? (string) $placement : 'bottom-end';
    $persist = in_array((string) $persist, ['cookie', 'local', 'none'], true) ? (string) $persist : 'cookie';
    $dismissible = filter_var($dismissible, FILTER_VALIDATE_BOOLEAN);
    $inline = filter_var($inline, FILTER_VALIDATE_BOOLEAN);
    $variantIcon = [
        'accent' => 'sl.linear.info-circle',
        'success' => 'sl.linear.check-circle',
        'warning' => 'sl.linear.danger-triangle',
        'danger' => 'sl.linear.danger-circle',
    ][$variant] ?? null;
    $iconPath = $icon !== null && !is_object($icon) ? (string) $icon : $variantIcon;
    $hasIcon = isset($indicator) || $iconPath;
    $state = [
        'data-notice' => $inline ? null : $placement,
        'data-notice-name' => $name ? (string) $name : null,
        'data-notice-persist' => $name ? $persist : null,
        'data-notice-expires' => $name ? (string) (int) $expires : null,
    ];
    if ($hidden !== null) {
        $state['data-hidden'] = filter_var($hidden, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
    }
@endphp
<div {{ $attributes->merge(['class' => 'notice notice--' . $variant . ' notice--' . $placement . ($inline ? ' notice--inline' : ''), 'role' => 'region', 'aria-label' => $label ?? $title])->merge($state) }}>
    @if($hasIcon || $title)
        <div class="notice__head">
            @isset($indicator)
                <span class="notice__icon">{{ $indicator }}</span>
            @elseif($iconPath)
                <span class="notice__icon"><x-icon :path="$iconPath" aria-hidden="true" /></span>
            @endisset
            @if($title)<span class="notice__title">{{ $title }}</span>@endif
        </div>
    @endif
    <div class="notice__description">{{ $description ?? $message ?? $slot }}</div>
    @isset($actions)<div class="notice__actions">{{ $actions }}</div>@endisset
    @if($dismissible)
        <button type="button" class="notice__close-button" data-notice-dismiss aria-label="{{ __('def.close') }}">
            @isset($close){{ $close }}@else<x-icon path="tb.outline.x" aria-hidden="true" />@endisset
        </button>
    @endif
</div>
