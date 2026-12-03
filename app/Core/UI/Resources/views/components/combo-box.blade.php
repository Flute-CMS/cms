@props(['name' => '', 'options' => [], 'value' => '', 'placeholder' => 'Select', 'label' => null, 'disabled' => false, 'required' => false, 'invalid' => false, 'description' => null, 'error' => null])
@php
    $id = $attributes->get('id', 'combo-box-' . preg_replace('/[^a-z0-9_-]/i', '-', $name));
    $options = collect($options)->map(static fn ($option) => is_array($option)
        ? ['value' => $option['value'] ?? $option['label'] ?? '', 'label' => $option['label'] ?? $option['value'] ?? '', 'disabled' => (bool) ($option['disabled'] ?? false)]
        : ['value' => $option, 'label' => $option, 'disabled' => false]);
    $listboxId = $id . '-listbox';
    $currentLabel = ($match = $options->firstWhere('value', $value)) ? $match['label'] : '';
@endphp
<div class="combo-box" data-ui-choice="combo-box" data-disabled="{{ $disabled ? 'true' : 'false' }}" data-invalid="{{ $invalid ? 'true' : 'false' }}">
    @if($label)<label class="label" data-slot="label" for="{{ $id }}">{{ $label }}</label>@endif
    <div class="combo-box__input-group">
        <input id="{{ $id }}" class="input" data-slot="input" data-choice-input role="combobox" aria-autocomplete="list" aria-controls="{{ $listboxId }}" aria-expanded="false" aria-activedescendant="" value="{{ $currentLabel }}" placeholder="{{ $placeholder }}" @disabled($disabled) @required($required) @if($invalid) aria-invalid="true" @endif {{ $attributes->except('id') }}>
        <button type="button" class="combo-box__trigger" data-choice-trigger aria-label="Show options" aria-controls="{{ $listboxId }}" aria-expanded="false" data-open="false" @disabled($disabled)><span data-slot="combo-box-trigger-default-icon" aria-hidden="true"><x-icon path="sl.linear.alt-arrow-down" /></span></button>
        <input type="hidden" name="{{ $name }}" value="{{ $value }}" data-choice-key data-field="{{ $name }}">
    </div>
    <div class="combo-box__popover" data-choice-popover hidden>
        <div id="{{ $listboxId }}" class="list-box" data-slot="list-box" data-choice-listbox role="listbox" aria-label="{{ $label ?: $placeholder }}">
            @foreach($options as $index => $option)<button type="button" id="{{ $id }}-option-{{ $index }}" class="list-box-item" data-slot="list-box-item" data-choice-option data-value="{{ $option['value'] }}" data-search="{{ $option['label'] }} {{ $option['value'] }}" role="option" aria-selected="{{ $option['value'] == $value ? 'true' : 'false' }}" tabindex="-1" @if($option['value'] == $value) data-selected="true" @endif @if($option['disabled']) disabled aria-disabled="true" data-disabled="true" @endif><span data-slot="label">{{ $option['label'] }}</span><span class="list-box-item__indicator" data-slot="list-box-item-indicator" aria-hidden="true"><x-icon path="sl.linear.unread" data-slot="list-box-item-indicator--checkmark" /></span></button>@endforeach
            <p data-choice-empty hidden>No results</p>
        </div>
    </div>
    @if($description !== null)<span id="{{ $id }}-description" class="description" data-slot="description">{{ $description }}</span>@endif
    <span id="{{ $id }}-error" class="field-error" data-slot="field-error" data-field-error="{{ $name }}" role="alert" aria-live="polite">{{ $error }}</span>
</div>
