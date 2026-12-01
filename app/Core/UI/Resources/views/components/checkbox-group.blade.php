@props(['name' => '', 'label' => null, 'description' => null, 'error' => null, 'required' => false, 'disabled' => false, 'variant' => 'primary'])
@php($isRequired = filter_var($required, FILTER_VALIDATE_BOOLEAN))
{{-- Group variant class has no CSS; pass variant down to each checkbox. --}}
<fieldset {{ $attributes->merge(['class' => 'checkbox-group checkbox-group--' . ($variant === 'secondary' ? 'secondary' : 'primary')]) }} data-required="{{ $isRequired ? 'true' : 'false' }}" data-required-message="{{ __('def.pick_one') }}" @disabled($disabled)>
    @if($label)<legend class="label">{{ $label }}</legend>@endif
    <div class="checkbox-group__items" data-ui-checkbox-group-items>{{ $slot }}</div>
    @if($description)<span class="description" data-slot="description">{{ $description }}</span>@endif
    @if($error)<span class="error-message" data-slot="error-message" data-field-error="{{ $name }}">{{ $error }}</span>@endif
</fieldset>
