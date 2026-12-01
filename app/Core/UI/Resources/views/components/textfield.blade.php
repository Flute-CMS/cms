@props(['name' => '', 'value' => '', 'label' => null, 'description' => null, 'type' => 'text', 'variant' => 'primary', 'fullWidth' => false, 'prefix' => null, 'suffix' => null, 'disabled' => false, 'required' => false, 'invalid' => false, 'error' => null])
@php
    $disabled = filter_var($disabled, FILTER_VALIDATE_BOOLEAN);
    $invalid = filter_var($invalid, FILTER_VALIDATE_BOOLEAN);
    $required = filter_var($required, FILTER_VALIDATE_BOOLEAN);
    // A server-supplied `error` message implies invalid so aria wiring (errormessage/
    // describedby) engages; old calls pass no `error`, so `$invalid` is untouched.
    $error = ($error !== null && trim((string) $error) !== '') ? (string) $error : null;
    $invalid = $invalid || $error !== null;
    $fullWidth = filter_var($fullWidth, FILTER_VALIDATE_BOOLEAN);
    $fieldKey = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $name) . '-' . random_int(1, PHP_INT_MAX);
    $errorId = 'field-error-' . $fieldKey;
    $descriptionId = 'field-description-' . $fieldKey;
    $describedBy = trim(($description !== null ? $descriptionId . ' ' : '') . ($invalid ? $errorId : ''));
    // `primary` emits no modifier on purpose: vendor's `.input-group--primary` rule is
    // empty and drops out of the compiled sheet — the base class IS the primary variant.
    // The group carries its own full-width modifier: textfield--full-width never reaches its input-group-input.
    $groupClass = trim(implode(' ', array_filter([
        'input-group',
        $variant === 'secondary' ? 'input-group--secondary' : null,
        $fullWidth ? 'input-group--full-width' : null,
    ])));
@endphp
@if ($type === 'number' && $prefix === null && $suffix === null)
    <x-number-field :name="$name" :value="$value" :label="$label" :description="$description" :variant="$variant" :fullWidth="$fullWidth"
        :disabled="$disabled" :required="$required" :invalid="$invalid" :error="$error" {{ $attributes }} />
@elseif ($type === 'date')
    <x-date-picker :name="$name" :value="$value" :label="$label" :description="$description" :disabled="$disabled" :required="$required" :invalid="$invalid"
        :id="$attributes->get('id', $name)" :min="$attributes->get('min')" :max="$attributes->get('max')" />
    <x-field-error :field="$name">{{ $error }}</x-field-error>
@else
<div data-field-root class="textfield{{ $fullWidth ? ' textfield--full-width' : '' }}" @if($disabled) data-disabled="true" @endif @if($invalid) data-invalid="true" @endif>
    @if($label !== null)<label class="label{{ $required ? ' label--required' : '' }}" data-slot="label" for="{{ $attributes->get('id', $name) }}">{{ $label }}</label>@endif
    @if ($type === 'time' || $type === 'datetime-local')
    <x-date-input-group :type="$type" :name="$name" :value="$value" :id="$attributes->get('id', $name)" :disabled="$disabled" :required="$required" :invalid="$invalid"
        :min="$attributes->get('min')" :max="$attributes->get('max')" />
    @else
    <div data-field-group class="{{ $groupClass }}" @if($disabled) data-disabled="true" @endif @if($invalid) data-invalid="true" @endif>
        @if($prefix !== null)<span class="input-group__prefix" data-slot="input-group-prefix">{{ $prefix }}</span>@endif
        <input type="{{ $type }}" name="{{ $name }}" value="{{ $value }}" id="{{ $attributes->get('id', $name) }}" data-field="{{ $name }}" data-slot="input-group-input" @if($disabled) data-disabled="true" @endif @if($invalid) data-invalid="true" aria-invalid="true" aria-errormessage="{{ $errorId }}" @endif @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif @disabled($disabled) @if($required) required @endif {{ $attributes->except('id')->class(['input-group__input']) }}>
        @if($suffix !== null)<span class="input-group__suffix" data-slot="input-group-suffix">{{ $suffix }}</span>@endif
    </div>
    @endif
    @if($description !== null)<span id="{{ $descriptionId }}" class="description" data-slot="description">{{ $description }}</span>@endif
    <span id="{{ $errorId }}" class="field-error" data-slot="field-error" data-field-error="{{ $name }}" role="alert" aria-live="polite">{{ $error }}</span>
</div>
@endif
