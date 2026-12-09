@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $name      = (string) $component->getProp('name', $component->getId());
    $label     = $component->getProp('label');
    $required  = (bool) $component->getProp('required', false);
    $disabled  = (bool) $component->getProp('disabled', false);
    $help      = $component->getProp('help');
    $value     = $component->getProp('value', $component->getProp('default'));
    $checked   = filter_var($value, FILTER_VALIDATE_BOOLEAN);
    $fieldId   = 'field-' . $name;
@endphp
{{-- Label/toggle/help are siblings so settings CSS can row them; drawers stack. --}}
<div class="flute-field flute-field--switch" data-field="{{ $name }}">
    @if($label)
        <label class="flute-field__label" for="{{ $fieldId }}" id="{{ $fieldId }}-label">{{ $label }}</label>
    @endif
    <label class="flute-field__switch" for="{{ $fieldId }}">
        <input type="hidden" name="{{ $name }}" value="0">
        <input
            class="flute-field__control flute-field__control--switch"
            id="{{ $fieldId }}"
            type="checkbox"
            name="{{ $name }}"
            value="1"
            @if($label) aria-labelledby="{{ $fieldId }}-label" @endif
            @if($checked) checked @endif
            @if($required) required @endif
            @disabled($disabled)
        >
    </label>
    @if($help)
        <small class="flute-field__help">{!! __($help) !!}</small>
    @endif
    <p class="flute-field__error" data-field-error="{{ $name }}" hidden></p>
</div>
