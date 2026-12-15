@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $name     = (string) $component->getProp('name', $component->getId());
    $label    = $component->getProp('label');
    $help     = $component->getProp('help');
    $required = (bool) $component->getProp('required', false);
    $multiple = (bool) $component->getProp('multiple', true);
    $source   = (string) $component->getProp('source', '');
    $value    = $component->getProp('value', $component->getProp('default'));
    $values   = array_values(array_filter(
        array_map('strval', is_array($value) ? $value : [$value]),
        static fn(string $v): bool => $v !== '',
    ));
    $multiple or $values = array_slice($values, 0, 1);

    // Options: explicit map wins, then a list source, then a remote alias.
    $remote = null;
    $options = \Flute\Admin\UI\Support\PickerSources::fromMap((array) $component->getProp('options', []));
    if ($source !== '' && \Flute\Admin\UI\Support\PickerSources::isList($source)) {
        $meta = [];
        foreach (\Flute\Admin\UI\Support\PickerSources::options($source) as $opt) {
            $meta[$opt['value']] = $opt;
        }
        $options = $options === []
            ? array_values($meta)
            : array_map(static fn(array $o): array => ($meta[$o['value']] ?? []) + $o, $options);
    } elseif ($source !== '' && \Flute\Admin\UI\Support\RemoteSelect::isAvailable($source)) {
        $remote = ['url' => (string) url('/admin/select/search'), 'entity' => $source];
        $options = array_merge($options, \Flute\Admin\UI\Support\PickerSources::remoteSelected($source, $values));
    }

    $only = $component->getProp('only');
    if (is_array($only)) {
        // Keep already-selected values visible even when they are outside the set,
        // so a save never silently drops them.
        $keep = array_flip(array_merge($only, $values));
        $options = array_values(array_filter($options, static fn(array $o): bool => isset($keep[$o['value']])));
    }

    $byValue = [];
    foreach ($options as $opt) {
        $byValue[$opt['value']] = $opt;
    }

    // Free entry: a saved value that is no option still shows as itself.
    $custom = (bool) $component->getProp('custom', false);
    if ($custom) {
        foreach ($values as $value) {
            if ($value !== '' && !isset($byValue[$value])) {
                $options[] = $byValue[$value] = ['value' => $value, 'label' => $value];
            }
        }
    }

    $fieldId = 'field-' . $name;
    $placeholder = $component->getProp('placeholder') ?: __($multiple ? 'def.picker.add' : 'def.picker.choose');
    $config = [
        'multiple' => $multiple,
        'required' => $required,
        'options' => $options,
        'remote' => $remote,
        'custom' => $custom,
        'text' => [
            'search' => __('def.search'),
            'empty' => __('def.picker.empty'),
            'type' => __('def.picker.type'),
            'all' => __('def.picker.select_all'),
            'none' => __('def.picker.select_none'),
            'selected' => __('def.picker.selected'),
            'clear' => __('def.clear'),
            'remove' => __('def.picker.remove'),
            'typeMore' => __('def.picker.type_more'),
            'custom' => __('def.picker.custom'),
        ],
    ];
@endphp
<div class="flute-field flute-field--picker" data-field="{{ $name }}">
    @if($label)
        <label class="flute-field__label" id="{{ $fieldId }}-label" for="{{ $fieldId }}">
            {{ $label }}
            @if($required)<span class="flute-field__required" aria-hidden="true">*</span>@endif
        </label>
    @endif

    <div class="flute-picker {{ $multiple ? '' : 'flute-picker--single' }}" data-picker data-name="{{ $name }}" @if($required) data-picker-required @if($component->getProp('requiredMessage')) data-msg-required="{{ __((string) $component->getProp('requiredMessage')) }}" @endif @endif>
        @if($multiple)
            {{-- Empty multiselect posts nothing; the sentinel lets the handler clear to []. --}}
            <input type="hidden" name="{{ $name }}__present" value="1">
        @endif
        <span data-picker-values>
            @foreach($values as $v)
                <input type="hidden" name="{{ $name }}{{ $multiple ? '[]' : '' }}" value="{{ $v }}">
            @endforeach
            @if(!$multiple && $values === [])
                <input type="hidden" name="{{ $name }}" value="">
            @endif
        </span>

        <div class="flute-picker__field">
            <span class="flute-picker__chips" data-picker-chips>
                @foreach($values as $v)
                    @php
                        $opt = $byValue[$v] ?? ['value' => $v, 'label' => $v];
                        $dot = \Flute\Admin\UI\Support\PickerSources::color($opt['color'] ?? null);
                    @endphp
                    <span class="flute-picker__chip" data-value="{{ $v }}">
                        @if($dot)
                            <span class="flute-picker__dot" style="--dot: {{ $dot }}"></span>
                        @endif
                        <span class="flute-picker__chip-label">{{ $opt['label'] }}</span>
                        @if($multiple)
                            <button type="button" class="flute-picker__chip-x" data-picker-remove aria-label="{{ __('def.picker.remove') }} {{ $opt['label'] }}">
                                <x-icon path="sl.linear.close-circle" />
                            </button>
                        @endif
                    </span>
                @endforeach
            </span>
            <button
                type="button"
                class="flute-picker__trigger"
                id="{{ $fieldId }}"
                data-picker-trigger
                aria-haspopup="listbox"
                aria-expanded="false"
                @if($label) aria-labelledby="{{ $fieldId }}-label" @endif
            >
                <span class="flute-picker__placeholder" @if(!$multiple && $values !== []) hidden @endif>{{ $placeholder }}</span>
                <x-icon path="{{ $multiple ? 'sl.linear.add-circle' : 'sl.linear.alt-arrow-down' }}" class="flute-picker__caret" />
            </button>
        </div>

        <div class="flute-picker__pop" popover="manual" data-picker-pop>
            <label class="flute-picker__search">
                <x-icon path="sl.linear.magnifer" />
                <input type="search" class="flute-picker__search-input" data-picker-search placeholder="{{ __('def.search') }}" autocomplete="off" aria-label="{{ __('def.search') }}">
            </label>
            <div class="flute-picker__list" role="listbox" data-picker-list @if($multiple) aria-multiselectable="true" @endif></div>
            @if($multiple)
                <div class="flute-picker__foot">
                    <span data-picker-count></span>
                    <button type="button" class="flute-picker__link" data-picker-clear>{{ __('def.clear') }}</button>
                </div>
            @endif
        </div>

        <template data-picker-chip>
            <span class="flute-picker__chip">
                <span class="flute-picker__chip-label"></span>
                <button type="button" class="flute-picker__chip-x" data-picker-remove>
                    <x-icon path="sl.linear.close-circle" />
                </button>
            </span>
        </template>

        <script type="application/json" data-picker-config>@json($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)</script>
    </div>

    @if($help)
        <small class="flute-field__help">{!! __($help) !!}</small>
    @endif
    <p class="flute-field__error" data-field-error="{{ $name }}" hidden></p>
</div>
