@props(['name' => '', 'value' => '', 'label' => null, 'description' => null, 'disabled' => false, 'required' => false, 'invalid' => false, 'variant' => 'primary', 'fullWidth' => false, 'error' => null])
@php
    $disabled = filter_var($disabled, FILTER_VALIDATE_BOOLEAN);
    $invalid = filter_var($invalid, FILTER_VALIDATE_BOOLEAN);
    $fullWidth = filter_var($fullWidth, FILTER_VALIDATE_BOOLEAN);
    $rootClasses = ['search-field'];
    if ($variant === 'secondary') { $rootClasses[] = 'search-field--secondary'; }
    if ($fullWidth) { $rootClasses[] = 'search-field--full-width'; }
    $groupClasses = ['search-field__group'];
    if ($fullWidth) { $groupClasses[] = 'search-field__group--full-width'; }
    $fieldKey = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $name) . '-' . random_int(1, PHP_INT_MAX);
    $errorId = 'field-error-' . $fieldKey;
    $descriptionId = 'field-description-' . $fieldKey;
    $describedBy = trim(($description !== null ? $descriptionId . ' ' : '') . ($invalid ? $errorId : ''));
    // Nested <x-icon> would take id/class/role from $attributes and strip them from it: keep the field's own copy.
    $field = $attributes;
    $inputId = $field->get('id', $name);
    $attributes = new \Illuminate\View\ComponentAttributeBag();
@endphp
<div data-field-root data-empty="{{ (string) $value === '' ? 'true' : 'false' }}" class="{{ implode(' ', $rootClasses) }}" @if($disabled) data-disabled="true" @endif @if($invalid) data-invalid="true" @endif>
    @if($label !== null)<label class="label" data-slot="label" for="{{ $inputId }}">{{ $label }}</label>@endif
    <div data-field-group class="{{ implode(' ', $groupClasses) }}" @if($disabled) data-disabled="true" @endif @if($invalid) data-invalid="true" @endif>
        <span class="search-field__search-icon" data-slot="search-field-search-icon" aria-hidden="true"><x-icon path="sl.linear.magnifer" /></span>
        <input type="search" name="{{ $name }}" value="{{ $value }}" id="{{ $inputId }}" data-field="{{ $name }}" data-slot="search-field-input" @if($disabled) data-disabled="true" @endif @if($invalid) data-invalid="true" aria-invalid="true" aria-errormessage="{{ $errorId }}" @endif @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif @disabled($disabled) @if($required) required @endif {{ $field->except('id')->class(['search-field__input']) }}>
        <button type="button" class="close-button search-field__clear-button" slot="clear" data-slot="search-field-clear-button" aria-label="{{ __('def.clear') }}" @if($disabled) data-disabled="true" @endif @disabled($disabled)><span data-slot="close-button-icon"><x-icon path="tb.outline.x" /></span></button>
    </div>
    @if($description !== null)<span id="{{ $descriptionId }}" class="description" data-slot="description">{{ $description }}</span>@endif
    <span id="{{ $errorId }}" class="field-error" data-slot="field-error" data-field-error="{{ $name }}" role="alert" aria-live="polite">{{ $error }}</span>
</div>
