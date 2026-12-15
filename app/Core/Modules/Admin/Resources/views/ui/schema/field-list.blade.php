@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    // One comma-separated text box; js/input/value-list.js draws it as chips.
    $name        = (string) $component->getProp('name', $component->getId());
    $label       = $component->getProp('label');
    $help        = $component->getProp('help');
    $placeholder = $component->getProp('placeholder');
    $value       = $component->getProp('value', $component->getProp('default', ''));
    $text        = is_array($value) ? implode(', ', array_filter($value, 'is_scalar')) : (string) $value;
    $numbers     = $component->getProp('type') === 'number';
    $urls        = $component->getProp('type') === 'url';
    $required    = (bool) $component->getProp('required', false);
    $fieldId     = 'field-' . $name;
@endphp
<div class="flute-field flute-field--list" data-field="{{ $name }}">
    @if($label)
        <label class="flute-field__label" for="{{ $fieldId }}">
            {{ $label }}
            @if($required)<span class="flute-field__required" aria-hidden="true">*</span>@endif
        </label>
    @endif
    <input class="flute-field__control" id="{{ $fieldId }}" type="text" name="{{ $name }}" value="{{ $text }}"
        autocomplete="off" data-value-list
        @if($numbers) data-list-numbers inputmode="decimal" @endif
        @if($urls) data-list-url data-list-err-url="{{ __('validator.list.url', ['value' => '%s']) }}" @endif
        @if($required) required @endif
        @foreach(['min', 'max', 'maxItems'] as $bound) @if(is_numeric($component->getProp($bound))) data-list-{{ strtolower($bound) }}="{{ $component->getProp($bound) }}" @endif @endforeach
        data-list-add="{{ $placeholder ?: __($numbers ? 'admin.list.add_number' : 'admin.list.add') }}"
        data-list-remove="{{ __('admin.list.remove') }}"
        data-list-err-number="{{ __('validator.list.number', ['value' => '%s']) }}"
        data-list-err-range="{{ __('validator.list.range', ['value' => '%s', 'min' => $component->getProp('min') ?? '…', 'max' => $component->getProp('max') ?? '…']) }}"
        data-list-err-count="{{ __('validator.list.count', ['count' => $component->getProp('maxItems')]) }}"
        placeholder="{{ $placeholder ?: __('admin.list.fallback') }}">
    <template data-list-chip>
        <span class="flute-picker__chip">
            <span class="flute-picker__chip-label"></span>
            <button type="button" class="flute-picker__chip-x" data-list-remove>
                <x-icon path="sl.linear.close-circle" />
            </button>
        </span>
    </template>
    @if($help)
        <small class="flute-field__help">{!! __($help) !!}</small>
    @endif
    <p class="flute-field__error" data-field-error="{{ $name }}" hidden></p>
</div>
