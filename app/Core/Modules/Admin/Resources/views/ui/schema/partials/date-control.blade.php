@php
    // $mode: 'date' (Y-m-d) · 'time' (H:i) · 'datetime' (Y-m-d H:i); $attrs: extra attributes on the posted input.
    $mode = $mode ?? 'date';
    $config = $config ?? match ($mode) {
        'time' => ['enableTime' => true, 'noCalendar' => true, 'dateFormat' => 'H:i'],
        'datetime' => ['enableTime' => true, 'dateFormat' => 'Y-m-d H:i'],
        default => ['dateFormat' => 'Y-m-d'],
    };
    $value = (string) ($value ?? '');
    $clearable = $clearable ?? false;
@endphp
<div class="flute-date datepicker-field" data-datepicker data-datepicker-config="{{ json_encode($config) }}">
    <button type="button" class="flute-date__icon" tabindex="-1" aria-hidden="true">
        <x-icon :path="$mode === 'time' ? 'sl.linear.clock-circle' : 'sl.linear.calendar-minimalistic'" />
    </button>
    <input class="flute-field__control datepicker-field__input" type="text" value="{{ $value }}" autocomplete="off"
        @if(!empty($id)) id="{{ $id }}" @endif
        @if(!empty($name)) name="{{ $name }}" @endif
        @foreach((array) ($attrs ?? []) as $attr => $attrValue) {{ $attr }}="{{ $attrValue }}" @endforeach>
    @if($clearable)
        <button type="button" class="datepicker-field__clear flute-date__clear" @if($value === '') style="display:none" @endif aria-label="{{ __('def.delete') }}">
            <x-icon path="sl.linear.close-circle" />
        </button>
    @endif
</div>
