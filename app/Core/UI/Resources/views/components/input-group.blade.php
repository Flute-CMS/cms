@props([
    'name' => '',
    'value' => '',
    'type' => 'text',
    'label' => null,
    'prefix' => null,
    'suffix' => null,
    'variant' => 'primary',
    'fullWidth' => false,
    'invalid' => false,
    'disabled' => false,
    'composer' => false,
])

@php
    $invalid = filter_var($invalid, FILTER_VALIDATE_BOOLEAN);
    $disabled = filter_var($disabled, FILTER_VALIDATE_BOOLEAN);
    // `primary` emits no modifier on purpose: vendor's `.input-group--primary` rule is
    // empty and drops out of the compiled sheet — the base class IS the primary variant.
    $classes = trim(implode(' ', array_filter([
        'input-group',
        $variant === 'secondary' ? 'input-group--secondary' : null,
        filter_var($fullWidth, FILTER_VALIDATE_BOOLEAN) ? 'input-group--full-width' : null,
        filter_var($composer, FILTER_VALIDATE_BOOLEAN) ? 'input-group--composer' : null,
    ])));
    // Textarea mode keys off data-slot: vendor's :has() rules align shell, prefix and suffix; no modifier class exists.
    $isTextarea = $type === 'textarea';
@endphp

<div class="{{ $classes }}" data-ui @if($invalid) data-invalid="true" @endif @if($disabled) data-disabled="true" aria-disabled="true" @endif>
    @if($prefix !== null)<span class="input-group__prefix" data-slot="input-group-prefix">{{ $prefix }}</span>@endif
    @if($isTextarea)
        <textarea name="{{ $name }}" data-slot="input-group-textarea" @if($label !== null) aria-label="{{ $label }}" @endif @if($invalid) aria-invalid="true" @endif @disabled($disabled) {{ $attributes->class(['input-group__input']) }}>{{ $value }}</textarea>
    @else
        <input type="{{ $type }}" name="{{ $name }}" value="{{ $value }}" data-slot="input-group-input" @if($label !== null) aria-label="{{ $label }}" @endif @if($invalid) aria-invalid="true" @endif @disabled($disabled) {{ $attributes->class(['input-group__input']) }}>
    @endif
    @if($suffix !== null)<span class="input-group__suffix" data-slot="input-group-suffix">{{ $suffix }}</span>@endif
</div>
