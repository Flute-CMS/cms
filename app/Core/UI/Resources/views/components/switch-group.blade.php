@props(['label' => null, 'description' => null, 'error' => null, 'orientation' => 'vertical', 'disabled' => false])
<fieldset {{ $attributes->merge(['class' => 'switch-group switch-group--' . ($orientation === 'horizontal' ? 'horizontal' : 'vertical')]) }} @disabled($disabled)>
    @if($label)<legend class="label">{{ $label }}</legend>@endif
    <div class="switch-group__items">{{ $slot }}</div>
    @if($description)<span class="description" data-slot="description">{{ $description }}</span>@endif
    @if($error)<span class="error-message" data-slot="error-message">{{ $error }}</span>@endif
</fieldset>
