@props(['name' => '', 'value' => '', 'label' => null, 'description' => null, 'disabled' => false, 'required' => false, 'invalid' => false, 'variant' => null, 'fullWidth' => false, 'error' => null])
@php
    $disabled = filter_var($disabled, FILTER_VALIDATE_BOOLEAN);
    $invalid = filter_var($invalid, FILTER_VALIDATE_BOOLEAN);
    $required = filter_var($required, FILTER_VALIDATE_BOOLEAN);
    $fullWidth = filter_var($fullWidth, FILTER_VALIDATE_BOOLEAN);
    $variantClass = $variant === 'secondary' ? ' number-field--secondary' : '';
    $rootClasses = 'number-field' . $variantClass . ($fullWidth ? ' number-field--full-width' : '');
    $groupClasses = 'number-field__group' . ($fullWidth ? ' number-field__group--full-width' : '');
    $fieldKey = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $name) . '-' . random_int(1, PHP_INT_MAX);
    $errorId = 'field-error-' . $fieldKey;
    $descriptionId = 'field-description-' . $fieldKey;
    $describedBy = trim(($description !== null ? $descriptionId . ' ' : '') . ($invalid ? $errorId : ''));
@endphp
<div data-field-root class="{{ $rootClasses }}" @if($disabled) data-disabled="true" @endif @if($invalid) data-invalid="true" @endif>
    @if($label !== null)<label class="label{{ $required ? ' label--required' : '' }}" data-slot="label" for="{{ $attributes->get('id', $name) }}">{{ $label }}</label>@endif
    <div data-field-group class="{{ $groupClasses }}" @if($disabled) data-disabled="true" @endif @if($invalid) data-invalid="true" @endif>
        <button type="button" class="number-field__decrement-button" slot="decrement" aria-label="{{ __('def.step_down') }}" @if($disabled) data-disabled="true" @endif @disabled($disabled) data-stepper="down"><span data-slot="number-field-decrement-button-icon"><x-icon path="tb.outline.minus" /></span></button>
        <input type="number" name="{{ $name }}" value="{{ $value }}" id="{{ $attributes->get('id', $name) }}" data-field="{{ $name }}" data-slot="number-field-input" @if($disabled) data-disabled="true" @endif @if($invalid) data-invalid="true" aria-invalid="true" aria-errormessage="{{ $errorId }}" @endif @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif @disabled($disabled) @if($required) required @endif {{ $attributes->except('id')->class(['number-field__input']) }}>
        <button type="button" class="number-field__increment-button" slot="increment" aria-label="{{ __('def.step_up') }}" @if($disabled) data-disabled="true" @endif @disabled($disabled) data-stepper="up"><span data-slot="number-field-increment-button-icon"><x-icon path="tb.outline.plus" /></span></button>
    </div>
    @if($description !== null)<span id="{{ $descriptionId }}" class="description" data-slot="description">{{ $description }}</span>@endif
    <span id="{{ $errorId }}" class="field-error" data-slot="field-error" data-field-error="{{ $name }}" role="alert" aria-live="polite"@if($error !== null && $error !== '') data-visible="true"@endif>{{ $error }}</span>
</div>
