@props([
    'type' => 'info',
    'title' => null,
    'icon' => null,
    'withClose' => true,
    // Legacy outlined alert maps to the kit transparent surface while preserving
    // the semantic status colour through its variant class.
    'onlyBorders' => false,
    // Opt-in prop-edit marker; Builder passes it only in Edit mode.
])

@php
    $variantMap = [
        'info' => 'accent',
        'accent' => 'accent',
        'primary' => 'accent',
        'success' => 'success',
        'warning' => 'warning',
        'error' => 'danger',
        'danger' => 'danger',
        'default' => 'default',
    ];
    $variant = $variantMap[(string) $type] ?? 'default';

    // Only danger and warning interrupt a screen reader (role=alert); the rest announce politely.
    $role = in_array($variant, ['danger', 'warning'], true) ? 'alert' : 'status';

    $iconPath = $icon ?? match ($variant) {
        'success' => 'sl.linear.check-circle',
        'danger' => 'sl.linear.close-circle',
        'warning' => 'sl.linear.danger-circle',
        default => 'sl.linear.info-circle',
    };
@endphp

<div {{ $attributes->merge(['class' => 'alert alert--' . $variant . (filter_var($onlyBorders, FILTER_VALIDATE_BOOLEAN) ? ' alert--outline' : ''), 'role' => $role]) }}>
    <div class="alert__indicator">
        <x-icon path="{{ $iconPath }}" data-slot="alert-default-icon" />
    </div>
    <div class="alert__content">
        @if ($title)
            <div class="alert__title">{{ $title }}</div>
        @endif
        <div class="alert__description">
            {{ $slot }}
        </div>
    </div>
    @if (filter_var($withClose, FILTER_VALIDATE_BOOLEAN))
        <button type="button" class="close-button" aria-label="{{ __('def.close') }}"
            data-hide-closest=".alert">
            <x-icon path="tb.outline.x" />
        </button>
    @endif
</div>
