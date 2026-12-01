@props(['name' => '', 'options' => [], 'value' => '', 'placeholder' => 'Select', 'overlay' => false, 'disabled' => false, 'required' => false, 'invalid' => false, 'description' => null, 'error' => null])
@php
    $id = $attributes->get('id', 'autocomplete-' . preg_replace('/[^a-z0-9_-]/i', '-', $name));
    $options = collect($options)->map(static fn ($option) => is_array($option)
        ? ['value' => $option['value'] ?? $option['label'] ?? '', 'label' => $option['label'] ?? $option['value'] ?? '', 'disabled' => (bool) ($option['disabled'] ?? false)]
        : ['value' => $option, 'label' => $option, 'disabled' => false]);
    $listboxId = $id . '-listbox';
    $currentLabel = ($match = $options->firstWhere('value', $value)) ? $match['label'] : '';
@endphp
@if (! $overlay)
    <div class="autocomplete" data-ui @if($invalid) data-invalid="true" @endif>
        <input class="autocomplete__trigger" id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" list="{{ $id }}-options" placeholder="{{ $placeholder }}" @disabled($disabled) @required($required) @if($invalid) aria-invalid="true" @endif {{ $attributes->except('id') }}>
        <datalist id="{{ $id }}-options">@foreach($options as $option)<option value="{{ $option['label'] }}"></option>@endforeach</datalist>
        @if($description !== null)<span id="{{ $id }}-description" class="description" data-slot="description">{{ $description }}</span>@endif
        <span id="{{ $id }}-error" class="field-error" data-slot="field-error" data-field-error="{{ $name }}" role="alert" aria-live="polite">{{ $error }}</span>
    </div>
@else
    <div class="autocomplete autocomplete--primary" data-ui-choice="autocomplete" data-disabled="{{ $disabled ? 'true' : 'false' }}" data-invalid="{{ $invalid ? 'true' : 'false' }}">
        <div class="autocomplete__trigger" data-choice-trigger>
            <input class="autocomplete__filter" id="{{ $id }}" data-choice-input role="combobox" aria-autocomplete="list" aria-controls="{{ $listboxId }}" aria-expanded="false" aria-activedescendant="" value="{{ $currentLabel }}" placeholder="{{ $placeholder }}" @disabled($disabled) @required($required) @if($invalid) aria-invalid="true" @endif {{ $attributes->except('id') }}>
            <input type="hidden" name="{{ $name }}" value="{{ $value }}" data-choice-key data-field="{{ $name }}">
            <button type="button" class="autocomplete__clear-button" data-choice-clear aria-label="Clear" @if($value === '' || $value === null) hidden @endif><x-icon path="tb.outline.x" data-slot="autocomplete-clear-button-icon" /></button>
            <span class="autocomplete__indicator" data-choice-indicator data-open="false" aria-hidden="true"><x-icon path="sl.linear.alt-arrow-down" /></span>
        </div>
        <div class="autocomplete__popover" data-choice-popover role="presentation" hidden>
            <div class="autocomplete__popover-dialog" data-choice-dialog role="dialog">
                <div id="{{ $listboxId }}" class="list-box" data-slot="list-box" data-choice-listbox role="listbox" aria-label="{{ $placeholder }}">
                    @foreach($options as $index => $option)<button type="button" id="{{ $id }}-option-{{ $index }}" class="list-box-item" data-slot="list-box-item" data-choice-option data-value="{{ $option['value'] }}" data-search="{{ $option['label'] }} {{ $option['value'] }}" role="option" aria-selected="{{ $option['value'] == $value ? 'true' : 'false' }}" tabindex="-1" @if($option['value'] == $value) data-selected="true" @endif @if($option['disabled']) disabled aria-disabled="true" data-disabled="true" @endif><span data-slot="label">{{ $option['label'] }}</span><span class="list-box-item__indicator" data-slot="list-box-item-indicator" aria-hidden="true"><x-icon path="sl.linear.unread" data-slot="list-box-item-indicator--checkmark" /></span></button>@endforeach
                    <p data-choice-empty hidden>No results</p>
                </div>
            </div>
        </div>
        @if($description !== null)<span id="{{ $id }}-description" class="description" data-slot="description">{{ $description }}</span>@endif
        <span id="{{ $id }}-error" class="field-error" data-slot="field-error" data-field-error="{{ $name }}" role="alert" aria-live="polite">{{ $error }}</span>
    </div>
@endif
