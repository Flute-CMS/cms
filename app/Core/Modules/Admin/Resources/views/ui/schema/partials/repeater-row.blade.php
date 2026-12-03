@php
    // One row of field-repeater: $name, $columns, $index (a number, or "__i__" in the template), $row, $spareRow.
    $base = $name . '[' . $index . ']';
    $position = is_int($index) ? $index + 1 : '';
@endphp
<div class="flute-repeater__row" role="row" data-repeater-row @if($spareRow) data-repeater-spare @endif>
    <input class="flute-field__control flute-repeater__order" type="number" step="any" inputmode="numeric"
        name="{{ $base }}[_order]" value="{{ $position }}" aria-label="{{ __('admin.rows.position') }}" data-repeater-order>
    @foreach($columns as $column)
        @php
            $cell = $row[$column['key']] ?? ($column['default'] ?? null);
            $cellName = $base . '[' . $column['key'] . ']';
            $cellLabel = __((string) ($column['label'] ?? $column['key']));
            $hint = isset($column['placeholder']) ? __((string) $column['placeholder']) : null;
        @endphp
        <div class="flute-repeater__cell @if($column['type'] === 'switch') flute-field--switch @endif" role="cell">
            @if($column['type'] === 'switch')
                <label class="flute-field__switch">
                    <input class="flute-field__control flute-field__control--switch" type="checkbox" name="{{ $cellName }}"
                        value="1" aria-label="{{ $cellLabel }}" @checked(filter_var($cell, FILTER_VALIDATE_BOOLEAN))>
                </label>
            @elseif($column['type'] === 'select')
                {{-- The kit's list (select.js upgrades it, also in a row added from the template); native without JS. --}}
                <div class="select-wrapper">
                    <select class="flute-field__control select__field" name="{{ $cellName }}" aria-label="{{ $cellLabel }}"
                        data-select data-mode="static" data-searchable="auto" data-search-threshold="6" data-positioning="dropdown"
                        data-initial-value="{{ json_encode((string) $cell) }}"
                        data-allow-empty="{{ array_key_exists('', (array) ($column['options'] ?? [])) ? 'true' : 'false' }}">
                        @foreach((array) ($column['options'] ?? []) as $option => $optionLabel)
                            <option value="{{ $option }}" @selected((string) $cell === (string) $option)>{{ __((string) $optionLabel) }}</option>
                        @endforeach
                    </select>
                </div>
            @elseif($column['type'] === 'number')
                <input class="flute-field__control" type="number" step="any" name="{{ $cellName }}" value="{{ is_scalar($cell) ? $cell : '' }}"
                    aria-label="{{ $cellLabel }}" @if($hint) placeholder="{{ $hint }}" @endif
                    @foreach(['min', 'max'] as $bound) @if(is_numeric($column[$bound] ?? null)) {{ $bound }}="{{ $column[$bound] }}" @endif @endforeach>
            @else
                @foreach(\Flute\Admin\UI\Form\LocalePanes::for($cellName, $cell, !empty($column['translatable']), $hint) as $pane)
                    @if($pane['locale'] !== null)<div class="flute-field__pane" data-i18n-pane="{{ $pane['locale'] }}" @if($pane['hidden']) hidden @endif>@endif
                    <input class="flute-field__control" type="text" name="{{ $pane['name'] }}" value="{{ $pane['value'] }}"
                        aria-label="{{ $cellLabel }}{{ $pane['locale'] !== null ? ' (' . strtoupper($pane['locale']) . ')' : '' }}"
                        @if($pane['placeholder']) placeholder="{{ $pane['placeholder'] }}" @endif
                        @if(is_int($column['maxlength'] ?? null)) maxlength="{{ $column['maxlength'] }}" @endif>
                    @if($pane['locale'] !== null)</div>@endif
                @endforeach
            @endif
        </div>
    @endforeach
    <div class="flute-repeater__tools" role="cell">
        <button type="button" class="flute-repeater__tool" data-repeater-up aria-label="{{ __('admin.rows.up') }}" title="{{ __('admin.rows.up') }}">
            <x-icon path="sl.linear.alt-arrow-up" />
        </button>
        <button type="button" class="flute-repeater__tool" data-repeater-down aria-label="{{ __('admin.rows.down') }}" title="{{ __('admin.rows.down') }}">
            <x-icon path="sl.linear.alt-arrow-down" />
        </button>
        <button type="button" class="flute-repeater__tool" data-repeater-remove aria-label="{{ __('admin.rows.remove') }}" title="{{ __('admin.rows.remove') }}">
            <x-icon path="sl.linear.trash-bin-trash" />
        </button>
    </div>
</div>
