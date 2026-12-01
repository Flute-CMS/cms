@props(['start' => null, 'end' => null, 'month' => null, 'name' => '', 'year' => null, 'valuePrefix' => null, 'disabled' => false, 'readOnly' => false, 'invalid' => false, 'disabledDates' => [], 'unavailableDates' => [], 'min' => null, 'max' => null])
@php
    $normalize = static fn ($value) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value) ? (string) $value : ($valuePrefix && is_numeric($value) ? $valuePrefix . '-' . str_pad((string) $value, 2, '0', STR_PAD_LEFT) : '');
    $startValue = $normalize($start);
    $endValue = $normalize($end);
    if ($startValue && $endValue && $startValue > $endValue) [$startValue, $endValue] = [$endValue, $startValue];
    $seed = $startValue ?: ($endValue ?: ($valuePrefix ? $valuePrefix . '-01' : ($month ?: 'today')));
    try {
        $current = new DateTimeImmutable($seed);
    } catch (Throwable) {
        $current = new DateTimeImmutable('today');
    }
    if ($year !== null) $current = $current->setDate((int) $year, (int) $current->format('n'), 1);
    $current = $current->modify('first day of this month');
    $gridStart = $current->modify('-' . ((int) $current->format('N') - 1) . ' days');
    $disabledDates = array_values(array_map('strval', $disabledDates));
    $unavailableDates = array_values(array_map('strval', $unavailableDates));
    $today = (new DateTimeImmutable('today'))->format('Y-m-d');
    $heading = \Carbon\Carbon::instance($current)->isoFormat('MMMM YYYY');
    $weekdays = array_map(static fn(int $offset) => \Carbon\Carbon::instance($gridStart->modify('+' . $offset . ' days'))->minDayName, range(0, 6));
@endphp
<div {{ $attributes->merge(['class' => 'range-calendar']) }} aria-label="{{ $heading }}" data-ui-range-calendar data-calendar-month="{{ $current->format('Y-m') }}" data-range-start="{{ $startValue }}" data-range-end="{{ $endValue }}" data-disabled-dates='@json($disabledDates)' data-unavailable-dates='@json($unavailableDates)' data-min="{{ $min }}" data-max="{{ $max }}" @if($disabled) data-disabled="true" @endif @if($readOnly) data-readonly="true" @endif @if($invalid) data-invalid="true" @endif>
    <header class="range-calendar__header" data-slot="range-calendar-header"><button type="button" class="calendar-year-picker__trigger" data-slot="calendar-year-picker-trigger" data-calendar-year-trigger aria-haspopup="grid" aria-expanded="false" aria-label="{{ __('def.calendar.choose_year', ['month' => $heading]) }}" @disabled($disabled || $readOnly)><span class="calendar-year-picker__trigger-heading" data-slot="calendar-year-picker-trigger-heading" data-calendar-year-label>{{ $heading }}</span><span class="calendar-year-picker__trigger-indicator" data-slot="calendar-year-picker-trigger-indicator" aria-hidden="true"><x-icon path="sl.linear.alt-arrow-right" /></span></button><button type="button" class="range-calendar__nav-button" data-calendar-nav="previous" aria-label="{{ __('def.calendar.prev_month') }}" @disabled($disabled || $readOnly)><x-icon path="sl.linear.alt-arrow-left" class="range-calendar__nav-button-icon" aria-hidden="true" /></button><button type="button" class="range-calendar__nav-button" data-calendar-nav="next" aria-label="{{ __('def.calendar.next_month') }}" @disabled($disabled || $readOnly)><x-icon path="sl.linear.alt-arrow-right" class="range-calendar__nav-button-icon" aria-hidden="true" /></button></header>
    <table class="range-calendar__grid" data-slot="range-calendar-grid" role="grid" aria-readonly="{{ $readOnly ? 'true' : 'false' }}"><thead class="range-calendar__grid-header"><tr class="range-calendar__grid-row">@foreach($weekdays as $weekday)<th class="range-calendar__header-cell" scope="col">{{ $weekday }}</th>@endforeach</tr></thead><tbody class="range-calendar__grid-body" data-calendar-grid-body>@for($slot = 0; $slot < 42; $slot++)@php
        $dateObject = $gridStart->modify('+' . $slot . ' days');
        $date = $dateObject->format('Y-m-d');
        $outside = $dateObject->format('Y-m') !== $current->format('Y-m');
        $unavailable = in_array($date, $unavailableDates, true);
        $blocked = $disabled || $unavailable || in_array($date, $disabledDates, true) || ($min && $date < $min) || ($max && $date > $max);
        $selected = $startValue && $date >= $startValue && (!$endValue || $date <= $endValue);
    @endphp@if($slot % 7 === 0)<tr class="range-calendar__grid-row">@endif<td><button type="button" class="range-calendar__cell" role="gridcell" data-value="{{ $date }}" data-selected="{{ $selected ? 'true' : 'false' }}" aria-selected="{{ $selected ? 'true' : 'false' }}" tabindex="{{ !$blocked && (($startValue && $date === $startValue) || (!$startValue && !$outside && $dateObject->format('j') === '1')) ? '0' : '-1' }}" @if($date === $startValue) data-selection-start="true" @endif @if($date === $endValue) data-selection-end="true" @endif @if($outside) data-outside-month="true" @endif @if($date === $today) data-today="true" @endif @if($blocked) disabled data-disabled="true" aria-disabled="true" @endif @if($unavailable) data-unavailable="true" @endif><span class="range-calendar__cell-button">{{ $dateObject->format('j') }}</span></button></td>@if($slot % 7 === 6)</tr>@endif @endfor</tbody></table>
    <div class="calendar-year-picker__year-grid" data-slot="calendar-year-picker-grid" data-calendar-year-grid role="grid" data-open="false">@foreach(range((int) $current->format('Y') - 5, (int) $current->format('Y') + 6) as $item)<button type="button" class="calendar-year-picker__year-cell" role="gridcell" data-year="{{ $item }}" aria-label="{{ $item }}" aria-selected="{{ $item === (int) $current->format('Y') ? 'true' : 'false' }}" data-selected="{{ $item === (int) $current->format('Y') ? 'true' : 'false' }}" tabindex="{{ $item === (int) $current->format('Y') ? '0' : '-1' }}">{{ $item }}</button>@endforeach</div>
    @if($name !== '')<input type="hidden" name="{{ $name }}[start]" value="{{ $startValue }}" data-range-start><input type="hidden" name="{{ $name }}[end]" value="{{ $endValue }}" data-range-end>@else<input type="hidden" value="{{ $startValue }}" data-range-start><input type="hidden" value="{{ $endValue }}" data-range-end>@endif
</div>
