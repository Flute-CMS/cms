@props(['name' => '', 'value' => '', 'label' => null, 'description' => null, 'invalid' => false, 'disabled' => false, 'readOnly' => false, 'required' => false, 'min' => null, 'max' => null, 'disabledDates' => [], 'unavailableDates' => [], 'calendar' => true, 'month' => null, 'selected' => null])
@php
    $value = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value) ? (string) $value : '';
    $selected = $selected ?? $value;
    $id = 'date-picker-' . bin2hex(random_bytes(6));
    $inputId = $attributes->get('id') ?: $id . '-input';
    $calendar = filter_var($calendar, FILTER_VALIDATE_BOOLEAN);
    $required = filter_var($required, FILTER_VALIDATE_BOOLEAN);
@endphp
<div {{ $attributes->except('id')->merge(['class' => 'date-picker']) }} data-ui-date-picker data-ui>
    @if($label)<label @class(['label', 'label--required' => $required]) data-slot="label" for="{{ $inputId }}">{{ $label }}</label>@endif
    <div class="date-input-group" data-invalid="{{ $invalid ? 'true' : 'false' }}" data-disabled="{{ $disabled ? 'true' : 'false' }}">@include('ui::partials.date-input', ['type' => 'date', 'name' => $name, 'value' => $value, 'inputId' => $inputId, 'disabled' => $disabled, 'readOnly' => $readOnly, 'required' => $required, 'invalid' => $invalid, 'min' => $min, 'max' => $max])@if($calendar)<button type="button" class="date-picker__trigger" data-slot="date-picker-trigger" data-date-picker-trigger aria-haspopup="dialog" aria-expanded="false" aria-controls="{{ $id }}-popover" @disabled($disabled || $readOnly)><span class="date-picker__trigger-indicator" aria-hidden="true"><x-icon path="sl.linear.calendar-minimalistic" /></span><span class="sr-only">{{ __('def.open_calendar') }}</span></button>@endif</div>
    @if($description)<span class="description" data-slot="description">{{ $description }}</span>@endif
    @if($calendar)<div id="{{ $id }}-popover" class="date-picker__popover" data-date-picker-popover role="dialog" aria-label="{{ $label ?? __('def.choose_date') }}" hidden tabindex="-1"><x-calendar :month="$month" :selected="$selected" :disabled="$disabled" :read-only="$readOnly" :min="$min" :max="$max" :disabled-dates="$disabledDates" :unavailable-dates="$unavailableDates" /></div>@endif
</div>
