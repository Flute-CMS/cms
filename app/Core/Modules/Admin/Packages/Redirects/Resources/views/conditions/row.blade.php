@php
    $tpl = $tpl ?? false;
    $cond = $cond ?? ['kind' => 'ip', 'name' => '', 'operator' => 'equals', 'value' => ''];
    $g = $g ?? 0;
    $c = $c ?? 0;
    $prefix = 'conditions[' . $g . '][' . $c . ']';
    $needsName = in_array($cond['kind'], $namedKinds, true);
@endphp
<div class="cond-row" data-cond-row data-and="{{ __('admin-redirects.conditions.and') }}">
    <div class="cond-row__cell cond-row__cell--kind">
        <div class="select-wrapper">
            <select
                class="flute-field__control select__field"
                data-select
                data-mode="static"
                data-searchable="false"
                data-cond-kind
                data-name="conditions[__G__][__C__][kind]"
                @if(!$tpl) name="{{ $prefix }}[kind]" @endif
                data-initial-value="{{ json_encode($cond['kind']) }}"
                aria-label="{{ __('admin-redirects.fields.condition_type.label') }}"
            >
                @foreach($kinds as $kind => $label)
                    <option value="{{ $kind }}" @if($cond['kind'] === $kind) selected @endif>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>

    {{-- admin-conditions.js mirrors `required` onto the hidden state: a required control in a [hidden] cell blocks submit silently. --}}
    <div class="cond-row__cell cond-row__cell--name" data-cond-name @if(!$needsName) hidden @endif>
        <input
            type="text"
            class="flute-field__control"
            data-name="conditions[__G__][__C__][name]"
            @if(!$tpl) name="{{ $prefix }}[name]" @endif
            @if($needsName) required @endif
            value="{{ $cond['name'] }}"
            placeholder="{{ __('admin-redirects.fields.condition_name.placeholder') }}"
            aria-label="{{ __('admin-redirects.fields.condition_name.label') }}"
        >
    </div>

    <div class="cond-row__cell cond-row__cell--operator">
        <div class="select-wrapper">
            <select
                class="flute-field__control select__field"
                data-select
                data-mode="static"
                data-searchable="false"
                data-name="conditions[__G__][__C__][operator]"
                @if(!$tpl) name="{{ $prefix }}[operator]" @endif
                data-initial-value="{{ json_encode($cond['operator']) }}"
                aria-label="{{ __('admin-redirects.fields.condition_operator.label') }}"
            >
                @foreach($operators as $operator => $label)
                    <option value="{{ $operator }}" @if($cond['operator'] === $operator) selected @endif>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="cond-row__cell cond-row__cell--value">
        <input
            type="text"
            class="flute-field__control"
            data-name="conditions[__G__][__C__][value]"
            @if(!$tpl) name="{{ $prefix }}[value]" @endif
            required
            value="{{ $cond['value'] }}"
            placeholder="{{ __('admin-redirects.fields.condition_value.placeholder') }}"
            aria-label="{{ __('admin-redirects.fields.condition_value.label') }}"
        >
    </div>

    <button
        type="button"
        class="cond-row__remove"
        data-cond-remove-row
        aria-label="{{ __('admin-redirects.buttons.remove_condition') }}"
        data-tooltip="{{ __('admin-redirects.buttons.remove_condition') }}"
    >
        <x-icon path="sl.linear.minus-circle" />
    </button>
</div>
