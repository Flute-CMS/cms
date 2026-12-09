@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $name     = (string) $component->getProp('name', $component->getId());
    $label    = $component->getProp('label');
    $required = (bool) $component->getProp('required', false);
    $help     = $component->getProp('help');
    $value    = $component->getProp('value', $component->getProp('default', ''));
    $rawOptions = (array) $component->getProp('options', []);

    $bgOptions = [];
    foreach ($rawOptions as $optValue => $optLabel) {
        $bgOptions[(string) $optValue] = ['label' => __((string) $optLabel)];
    }
@endphp
<div class="flute-field flute-field--buttongroup" data-field="{{ $name }}">
    @if($label)
        <span class="flute-field__label" id="{{ $name }}-label">{{ __($label) }}@if($required)<span class="flute-field__required">*</span>@endif</span>
    @endif
    <x-fields.buttongroup
        :name="$name"
        :options="$bgOptions"
        :value="$value"
        size="medium"
        color="primary" />
    @if($help)
        <small class="flute-field__help">{!! __($help) !!}</small>
    @endif
    <p class="flute-field__error" data-field-error="{{ $name }}" hidden></p>
</div>
