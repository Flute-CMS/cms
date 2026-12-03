@props(['name' => '', 'id' => $name, 'checked' => false, 'label' => null, 'description' => null, 'error' => null, 'invalid' => false, 'disabled' => false, 'value' => '1', 'size' => null])
@php
    $disabled = filter_var($disabled, FILTER_VALIDATE_BOOLEAN);
    $invalid = filter_var($invalid, FILTER_VALIDATE_BOOLEAN) || (bool) $error;
    $sizeMod = in_array((string) $size, ['sm', 'md', 'lg'], true) ? ' switch--' . $size : '';
    $fieldKey = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $name) . '-' . random_int(1, PHP_INT_MAX);
    $errorId = 'field-error-' . $fieldKey;
    $descriptionId = 'field-description-' . $fieldKey;
    $describedBy = trim(($description !== null ? $descriptionId . ' ' : '') . ($invalid ? $errorId : ''));
@endphp
<label class="switch{{ $sizeMod }}" data-field-root data-ui data-selected="{{ $checked ? 'true' : 'false' }}" aria-checked="{{ $checked ? 'true' : 'false' }}" data-disabled="{{ $disabled ? 'true' : 'false' }}" data-invalid="{{ $invalid ? 'true' : 'false' }}">
    <input type="checkbox" name="{{ $name }}" id="{{ $id }}" value="{{ $value }}" data-field="{{ $name }}" @checked($checked) @disabled($disabled) @if($invalid) aria-invalid="true" aria-errormessage="{{ $errorId }}" @endif @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif {{ $attributes->except('class') }}>
    <span data-slot="switch-content" class="switch__row">
        <span class="switch__control"><span class="switch__thumb">@isset($thumb)<span>{{ $thumb }}</span>@endisset</span></span>
        @if($label)<span class="switch__content"><span class="switch__label" data-slot="label">{{ $label }}</span></span>@endif
    </span>
    @if($description !== null)<span id="{{ $descriptionId }}" class="description" data-slot="description">{{ $description }}</span>@endif
    <span id="{{ $errorId }}" class="field-error" data-slot="field-error" data-field-error="{{ $name }}" role="alert" aria-live="polite">{{ $error }}</span>
</label>
