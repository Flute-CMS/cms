@props(['name', 'legend' => null, 'variant' => null, 'description' => null, 'error' => null, 'invalid' => false, 'required' => false])
@php
    $invalid = filter_var($invalid, FILTER_VALIDATE_BOOLEAN);
    $required = filter_var($required, FILTER_VALIDATE_BOOLEAN);
    $descriptionId = $name . '-description';
    $errorId = $name . '-error';
@endphp
<fieldset {{ $attributes->merge(['class' => 'radio-group']) }} data-orientation="{{ $variant === 'inline' ? 'horizontal' : 'vertical' }}" @if($invalid) data-invalid="true" @endif @if($required) aria-required="true" @endif @if($description !== null) aria-describedby="{{ $descriptionId }}" @endif>
@if($legend)<legend class="fieldset__legend">{{ $legend }}</legend>@endif
@if($description !== null)<span id="{{ $descriptionId }}" class="description" data-slot="description">{{ $description }}</span>@endif
{{ $slot }}
<span id="{{ $errorId }}" class="field-error" data-slot="field-error" data-field-error="{{ $name }}" role="alert" aria-live="polite">{{ $error }}</span>
</fieldset>
