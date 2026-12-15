@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $name        = (string) $component->getProp('name', $component->getId());
    $label       = $component->getProp('label');
    $required    = (bool) $component->getProp('required', false);
    $help        = $component->getProp('help');
    $multiple    = (bool) $component->getProp('multiple', false);
    $options     = (array) $component->getProp('options', []);
    $placeholder = $component->getProp('placeholder');
    $searchable  = $component->getProp('searchable', 'auto'); // auto|true|false
    $allowEmpty  = (bool) $component->getProp('allowEmpty', !$required && !$multiple);
    $value       = $component->getProp('value', $component->getProp('default'));
    $selected    = is_array($value) ? array_map('strval', $value) : [(string) $value];
    $initial     = $multiple ? $selected : ($selected[0] ?? '');
    $fieldId     = 'field-' . $name;
    $optionsMeta = (array) $component->getProp('optionsMeta', []);
    $groups      = (array) $component->getProp('groups', []);

    // Remote mode: options load from /admin/select/search; only selected values are printed server-side.
    $remote      = (string) $component->getProp('remote', '');
    $remoteOpts  = (array) $component->getProp('remoteOptions', []);
    $remoteAttrs = [];
    if ($remote !== '' && \Flute\Admin\UI\Support\RemoteSelect::isAvailable($remote)) {
        $remoteAttrs = \Flute\Admin\UI\Support\RemoteSelect::attributes($remote, $remoteOpts);
        $preloaded = \Flute\Admin\UI\Support\RemoteSelect::preload($remote, $value, $remoteOpts);
        if ($preloaded !== []) {
            $options = [];
            foreach ($preloaded as $preValue => $meta) {
                $options[$preValue] = (string) ($meta['text'] ?? $preValue);
                $optionsMeta[$preValue] = $meta;
            }
        }
    }
@endphp
{{-- data-select: upgraded on htmx:afterSettle; native <select> is the no-JS fallback. --}}
<div class="flute-field flute-field--select" data-field="{{ $name }}">
    @if($label)
        <label class="flute-field__label" for="{{ $fieldId }}">
            {{ $label }}
            @if($required)<span class="flute-field__required" aria-hidden="true">*</span>@endif
        </label>
    @endif
    <div class="select-wrapper">
        {{-- Empty multiselect posts nothing; sentinel lets the persister clear to []. --}}
        @if($multiple)
            <input type="hidden" name="{{ $name }}__present" value="1">
        @endif
        <select
            class="flute-field__control select__field"
            id="{{ $fieldId }}"
            name="{{ $name }}{{ $multiple ? '[]' : '' }}"
            data-select
            @if($remoteAttrs === [])
                data-mode="static"
                data-searchable="{{ $searchable }}"
            @endif
            data-search-threshold="6"
            data-positioning="dropdown"
            @foreach($remoteAttrs as $attrName => $attrValue)
                {{ $attrName }}="{{ $attrValue }}"
            @endforeach
            data-initial-value="{{ json_encode($initial) }}"
            @if($placeholder) placeholder="{{ $placeholder }}" @endif
            data-allow-empty="{{ $allowEmpty ? 'true' : 'false' }}"
            @if($multiple) multiple @endif
            @if($required) required @endif
        >
            @if(!$multiple && ($placeholder || $allowEmpty) && !array_key_exists('', $options))
                <option value="">{{ $placeholder }}</option>
            @endif
            @php
                $selectGroups = [];
                foreach ($groups as $heading => $keys) {
                    $keys = array_values(array_filter((array) $keys, static fn ($key) => array_key_exists($key, $options)));
                    if ($keys !== []) {
                        $selectGroups[(string) $heading] = $keys;
                    }
                }
                $ungrouped = array_values(array_diff(array_map('strval', array_keys($options)), array_map('strval', array_merge([], ...array_values($selectGroups)))));
                if ($ungrouped !== []) {
                    $selectGroups[$selectGroups === [] ? '' : (string) __('def.checklist.ungrouped')] = $ungrouped;
                }
            @endphp
            @foreach($selectGroups as $heading => $keys)
            @if($heading !== '')<optgroup label="{{ $heading }}">@endif
            @foreach($keys as $optValue)
                @php
                    $optLabel = $options[$optValue];
                    $optMeta = $optionsMeta[$optValue] ?? null;
                    // An icon path is inlined as SVG so the client select can render it.
                    if (is_array($optMeta) && is_string($optMeta['icon'] ?? null) && $optMeta['icon'] !== '' && !str_contains($optMeta['icon'], '<')) {
                        $optMeta['icon'] = (string) app(\Flute\Core\Modules\Icons\Services\IconFinder::class)->loadFile($optMeta['icon']);
                    }
                @endphp
                <option
                    value="{{ $optValue }}"
                    @if($optMeta) data-data="{{ json_encode(array_merge(['text' => $optLabel], (array) $optMeta), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}" @endif
                    @if(in_array((string) $optValue, $selected, true)) selected @endif
                >{{ $optLabel }}</option>
            @endforeach
            @if($heading !== '')</optgroup>@endif
            @endforeach
        </select>
    </div>
    @if($help)
        <small class="flute-field__help">{!! __($help) !!}</small>
    @endif
    <p class="flute-field__error" data-field-error="{{ $name }}" hidden></p>
</div>
