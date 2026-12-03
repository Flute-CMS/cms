@props(['name' => '', 'start' => '', 'end' => '', 'label' => null, 'description' => null, 'invalid' => false, 'disabled' => false, 'readOnly' => false, 'required' => false, 'min' => null, 'max' => null, 'disabledDates' => [], 'unavailableDates' => [], 'calendar' => true, 'month' => null])
@php
    $valid = static fn ($value) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value) ? (string) $value : '';
    $start = $valid($start);
    $end = $valid($end);
    if ($start && $end && $start > $end) [$start, $end] = [$end, $start];
    $id = 'date-range-picker-' . bin2hex(random_bytes(6));
    $calendar = filter_var($calendar, FILTER_VALIDATE_BOOLEAN);
    $required = filter_var($required, FILTER_VALIDATE_BOOLEAN);
    $shared = ['type' => 'date', 'disabled' => $disabled, 'readOnly' => $readOnly, 'required' => $required, 'invalid' => $invalid, 'min' => $min, 'max' => $max];
@endphp
<div {{ $attributes->merge(['class' => 'date-range-picker']) }} data-ui-date-range-picker data-ui>
    @if($label)<span id="{{ $id }}-label" @class(['label', 'label--required' => $required]) data-slot="label">{{ $label }}</span>@endif
    <div class="date-input-group" data-invalid="{{ $invalid ? 'true' : 'false' }}" data-disabled="{{ $disabled ? 'true' : 'false' }}" @if($label) aria-labelledby="{{ $id }}-label" @endif>@include('ui::partials.date-input', $shared + ['name' => $name . '[start]', 'value' => $start, 'inputSlot' => 'start'])<span class="date-range-picker__range-separator" aria-hidden="true">–</span>@include('ui::partials.date-input', $shared + ['name' => $name . '[end]', 'value' => $end, 'inputSlot' => 'end'])@if($calendar)<button type="button" class="date-range-picker__trigger" data-slot="date-range-picker-trigger" data-date-range-picker-trigger aria-haspopup="dialog" aria-expanded="false" aria-controls="{{ $id }}-popover" @disabled($disabled || $readOnly)><span class="date-range-picker__trigger-indicator" aria-hidden="true"><x-icon path="sl.linear.calendar-minimalistic" /></span><span class="sr-only">{{ __('def.open_calendar') }}</span></button>@endif</div>
    @if($description)<span class="description" data-slot="description">{{ $description }}</span>@endif
    @if($calendar)<div id="{{ $id }}-popover" class="date-range-picker__popover" data-date-range-picker-popover role="dialog" aria-label="{{ $label ?? __('def.choose_date_range') }}" hidden tabindex="-1"><x-range-calendar :month="$month" :start="$start" :end="$end" :disabled="$disabled" :read-only="$readOnly" :min="$min" :max="$max" :disabled-dates="$disabledDates" :unavailable-dates="$unavailableDates" /></div>@endif
</div>
