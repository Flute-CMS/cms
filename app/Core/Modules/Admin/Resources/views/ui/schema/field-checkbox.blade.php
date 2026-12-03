@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $name     = (string) $component->getProp('name', $component->getId());
    $label    = $component->getProp('label');
    $required = (bool) $component->getProp('required', false);
    $help     = $component->getProp('help');
    $value    = $component->getProp('value', $component->getProp('default'));
    $checked  = filter_var($value, FILTER_VALIDATE_BOOLEAN);
    $fieldId  = 'field-' . $name;
@endphp
<div class="flute-field flute-field--checkbox" data-field="{{ $name }}">
    <label class="flute-field__checkbox" for="{{ $fieldId }}">
        <input type="hidden" name="{{ $name }}" value="0">
        <input
            class="flute-field__control flute-field__control--checkbox"
            id="{{ $fieldId }}"
            type="checkbox"
            name="{{ $name }}"
            value="1"
            @if($checked) checked @endif
            @if($required) required @endif
        >
        @if($label)
            <span class="flute-field__label">{{ __($label) }}</span>
        @endif
    </label>
    @if($help)
        <small class="flute-field__help">{!! __($help) !!}</small>
    @endif
    <p class="flute-field__error" data-field-error="{{ $name }}" hidden></p>
</div>
