@props(['name' => '', 'label' => null, 'description' => null, 'error' => null, 'selectionMode' => 'single', 'required' => false, 'disabled' => false])
@php($labelId = $label ? 'tag-group-label-' . substr(md5($name . $label), 0, 10) : null)
<div {{ $attributes->merge(['class' => 'tag-group']) }} data-ui-tag-group data-name="{{ $name }}" data-selection-mode="{{ $selectionMode === 'multiple' ? 'multiple' : 'single' }}" data-required="{{ filter_var($required, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false' }}" @if(filter_var($disabled, FILTER_VALIDATE_BOOLEAN)) data-disabled="true" @endif>
    @if($label)<span class="label" id="{{ $labelId }}">{{ $label }}</span>@endif
    <div class="tag-group__list" role="group" @if($labelId) aria-labelledby="{{ $labelId }}" @endif>{{ $slot }}</div>
    @if($name !== '')<span data-tag-group-values></span>@endif
    @if($description)<span class="description" data-slot="description">{{ $description }}</span>@endif
    @if($error)<span class="error-message" data-slot="error-message" data-field-error="{{ $name }}">{{ $error }}</span>@endif
</div>
