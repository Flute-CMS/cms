@props(['name' => '', 'label' => '', 'options' => [], 'yoyo' => false, 'value' => '', 'placeholder' => '', 'allowEmpty' => false, 'allowAdd' => false, 'readOnly' => false, 'datalist' => [], 'native' => false, 'searchable' => null, 'searchThreshold' => 10, 'invalid' => false, 'disabled' => false, 'description' => null, 'variant' => null, 'fullWidth' => false, 'icons' => [], 'required' => false, 'groups' => []])
@php
    // The custom (kit trigger + list-box popover) path needs server-known options:
    // raw <option> slots, datalist/free entry (allowAdd) and multi-selects stay native.
    $hasSlotOptions = trim((string) $slot) !== '';
    $isMultiple = is_array($value) || $attributes->has('multiple');
    $isNative = $native || $readOnly || $allowAdd || $hasSlotOptions || $isMultiple || $datalist;
    $id = $attributes->get('id', $name);
    $listboxId = $id . '-listbox';
    $descriptionId = $id . '-description';
    $errorId = $id . '-error';
    $disabled = filter_var($disabled, FILTER_VALIDATE_BOOLEAN) || $attributes->has('disabled');
    $fullWidth = filter_var($fullWidth, FILTER_VALIDATE_BOOLEAN);
    // Upstream emits full-width on both the field and the trigger; `.select--primary`
    // carries no styles upstream, so only `secondary` gets a modifier.
    $selectClass = 'select' . ($variant === 'secondary' ? ' select--secondary' : '') . ($fullWidth ? ' select--full-width' : '');
    $triggerClass = 'select__trigger' . ($fullWidth ? ' select__trigger--full-width' : '');

    $accessibleName = $label ?: ($attributes->get('aria-label') ?: ($placeholder ?: $name));
    $hasSearch = $searchable ?? count($options) > (int) $searchThreshold;

    // heading => option keys; '' holds the options under no heading (all of them when there are no groups).
    $choiceGroups = [];
    foreach ((array) $groups as $heading => $keys) {
        $keys = array_values(array_filter((array) $keys, static fn ($key) => array_key_exists($key, $options)));
        if ($keys !== []) {
            $choiceGroups[(string) $heading] = $keys;
        }
    }
    $ungrouped = array_values(array_diff(array_map('strval', array_keys($options)), array_map('strval', array_merge([], ...array_values($choiceGroups)))));
    if ($ungrouped !== []) {
        if ($choiceGroups === []) {
            $choiceGroups[''] = $ungrouped;
        } else {
            $choiceGroups[(string) __('def.checklist.ungrouped')] = $ungrouped;
        }
    }
    $optionIndex = 0;

    $currentLabel = null;
    if (!$isNative) {
        $currentLabel = $options[$value] ?? null;
        if ($currentLabel === null && !$allowEmpty && $options !== []) {
            $value = array_key_first($options);
            $currentLabel = $options[$value];
        }
    }
@endphp
@if($isNative)
<div class="{{ $selectClass }}" data-ui @if($invalid) data-invalid="true" @endif>
    @if($label)<label @class(['label', 'label--required' => filter_var($required, FILTER_VALIDATE_BOOLEAN)]) data-slot="label" for="{{ $id }}">{{ $label }}</label>@endif
    <span class="select__native-wrap">
        <select name="{{ $name }}" data-field="{{ $name }}" id="{{ $id }}" class="{{ $triggerClass }}" @if($yoyo)yoyo @endif @disabled($readOnly || $disabled) @if($datalist) list="datalist-{{ $id }}" @endif @if($description !== null) aria-describedby="{{ $descriptionId }}" @endif {{ $attributes->except('id') }}>
            @if($allowEmpty)<option value="" @selected(empty($value) || !isset($options[$value]))>{{ $placeholder ?: __('def.select_option') }}</option>@endif
            @foreach($choiceGroups as $heading => $keys)
                @if($heading !== '')<optgroup label="{{ $heading }}">@endif
                @foreach($keys as $key)@php($option = $options[$key])<option value="{{ $key }}" @if(is_array($value) && in_array($key, $value)) selected @elseif(isset($value[$key]) && $value[$key] == $option) selected @elseif($key == $value) selected @endif>{{ $option }}</option>@endforeach
                @if($heading !== '')</optgroup>@endif
            @endforeach
            {{ $slot }}
        </select>
        @unless($isMultiple || $attributes->has('size'))<span class="select__indicator" data-slot="select-default-indicator" aria-hidden="true"><x-icon path="sl.linear.alt-arrow-down" /></span>@endunless
    </span>
    @if($datalist)<datalist id="datalist-{{ $id }}">@foreach($datalist as $item)<option value="{{ $item }}"></option>@endforeach</datalist>@endif
    @if($description !== null)<span id="{{ $descriptionId }}" class="description" data-slot="description">{{ $description }}</span>@endif
    <span id="{{ $errorId }}" class="field-error" data-slot="field-error" data-field-error="{{ $name }}" role="alert" aria-live="polite"></span>
</div>
@else
<div class="{{ $selectClass }}" data-ui-choice="select" data-disabled="{{ $disabled ? 'true' : 'false' }}" @if($invalid) data-invalid="true" @endif>
    @if($label)<label @class(['label', 'label--required' => filter_var($required, FILTER_VALIDATE_BOOLEAN)]) data-slot="label" for="{{ $id }}">{{ $label }}</label>@endif
    <input type="hidden" name="{{ $name }}" value="{{ $value }}" data-choice-input data-field="{{ $name }}" @if($yoyo)yoyo @endif>
    {{-- Without scripts the list cannot open: a native select takes over (same name, later in the form, so its value wins). --}}
    <noscript><span class="select__native-wrap"><select name="{{ $name }}" id="{{ $id }}-native" class="{{ $triggerClass }}" aria-label="{{ $accessibleName }}" @disabled($disabled)>
        @if($allowEmpty)<option value="" @selected($currentLabel === null)>{{ $placeholder ?: __('def.select_option') }}</option>@endif
        @foreach($choiceGroups as $heading => $keys)
            @if($heading !== '')<optgroup label="{{ $heading }}">@endif
            @foreach($keys as $key)<option value="{{ $key }}" @selected($key == $value)>{{ $options[$key] }}</option>@endforeach
            @if($heading !== '')</optgroup>@endif
        @endforeach
    </select><span class="select__indicator" data-slot="select-default-indicator" aria-hidden="true"><x-icon path="sl.linear.alt-arrow-down" /></span></span></noscript>
    <div class="select__trigger-wrap">
    <button type="button" id="{{ $id }}" class="{{ $triggerClass }}" data-choice-trigger aria-haspopup="listbox" aria-expanded="false" aria-controls="{{ $listboxId }}" @disabled($disabled) @if($description !== null) aria-describedby="{{ $descriptionId }}" @endif {{ $attributes->except('id') }}>
        @if($icons)<span class="select__icon-slot" data-choice-icon>@if(isset($icons[$value]))<img class="select__icon" data-slot="icon" src="{{ $icons[$value] }}" alt="" width="16" height="16">@endif</span>@endif
        <span class="select__value" data-choice-value @if($currentLabel === null) data-placeholder="true" @endif>{{ $currentLabel ?? ($placeholder ?: __('def.select_option')) }}</span>
        <span class="select__indicator" data-slot="select-default-indicator" data-choice-indicator data-open="false" aria-hidden="true"><x-icon path="sl.linear.alt-arrow-down" /></span>
    </button>
    <div class="select__popover" data-choice-popover hidden>
        @if($hasSearch)<div class="select__search"><x-icon path="sl.linear.magnifer" /><input type="text" inputmode="search" class="select__search-input" data-choice-search autocomplete="off" spellcheck="false" aria-controls="{{ $listboxId }}" aria-label="{{ __('def.search') }}" placeholder="{{ __('def.search') }}"></div>@endif
        <div id="{{ $listboxId }}" class="list-box" data-slot="list-box" data-choice-listbox role="listbox" aria-label="{{ $accessibleName }}">
            @if($allowEmpty)<button type="button" id="{{ $id }}-option-empty" class="list-box-item" data-slot="list-box-item" data-choice-option data-value="" role="option" aria-selected="{{ $currentLabel === null ? 'true' : 'false' }}" tabindex="-1" @if($currentLabel === null) data-selected="true" @endif><span data-slot="label">{{ $placeholder ?: __('def.select_option') }}</span><span class="list-box-item__indicator" data-slot="list-box-item-indicator" aria-hidden="true"><x-icon path="sl.linear.unread" data-slot="list-box-item-indicator--checkmark" /></span></button>@endif
            @foreach($choiceGroups as $heading => $keys)
            @if($heading !== '')<div class="list-box-section" data-choice-section role="group" aria-label="{{ $heading }}"><span class="list-box-section__header" aria-hidden="true">{{ $heading }}</span>@endif
            @foreach($keys as $key)@php($option = $options[$key])<button type="button" id="{{ $id }}-option-{{ $optionIndex++ }}" class="list-box-item" data-slot="list-box-item" data-choice-option data-value="{{ $key }}" role="option" aria-selected="{{ $key == $value ? 'true' : 'false' }}" tabindex="-1" @if($key == $value) data-selected="true" @endif>@if(isset($icons[$key]))<img class="select__icon" data-slot="icon" src="{{ $icons[$key] }}" alt="" width="16" height="16" loading="lazy">@endif<span data-slot="label">{{ $option }}</span><span class="list-box-item__indicator" data-slot="list-box-item-indicator" aria-hidden="true"><x-icon path="sl.linear.unread" data-slot="list-box-item-indicator--checkmark" /></span></button>@endforeach
            @if($heading !== '')</div>@endif
            @endforeach
            @if($hasSearch)<p class="select__empty" data-choice-empty hidden>{{ __('def.nothing_found') }}</p>@endif
        </div>
    </div>
    </div>
    @if($description !== null)<span id="{{ $descriptionId }}" class="description" data-slot="description">{{ $description }}</span>@endif
    <span id="{{ $errorId }}" class="field-error" data-slot="field-error" data-field-error="{{ $name }}" role="alert" aria-live="polite"></span>
</div>
@endif
