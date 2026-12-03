@props(['month' => null, 'selected' => null, 'name' => '', 'year' => null, 'valuePrefix' => null, 'disabled' => false, 'readOnly' => false, 'invalid' => false, 'disabledDates' => [], 'unavailableDates' => [], 'min' => null, 'max' => null])
@php
    $selectedValue = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $selected) ? (string) $selected : ($valuePrefix && is_numeric($selected) ? $valuePrefix . '-' . str_pad((string) $selected, 2, '0', STR_PAD_LEFT) : '');
    $seed = $selectedValue ?: ($valuePrefix ? $valuePrefix . '-01' : ($month ?: 'today'));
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
    $id = 'calendar-' . bin2hex(random_bytes(6));
    $heading = \Carbon\Carbon::instance($current)->isoFormat('MMMM YYYY');
    $weekdays = array_map(static fn(int $offset) => \Carbon\Carbon::instance($gridStart->modify('+' . $offset . ' days'))->minDayName, range(0, 6));
@endphp
<div {{ $attributes->merge(['class' => 'calendar']) }} id="{{ $id }}" aria-label="{{ $heading }}" data-ui-calendar data-calendar-month="{{ $current->format('Y-m') }}" data-selected-value="{{ $selectedValue }}" data-disabled-dates='@json($disabledDates)' data-unavailable-dates='@json($unavailableDates)' data-min="{{ $min }}" data-max="{{ $max }}" @if($disabled) data-disabled="true" @endif @if($readOnly) data-readonly="true" @endif @if($invalid) data-invalid="true" @endif>
    <header class="calendar__header" data-slot="calendar-header"><button type="button" class="calendar-year-picker__trigger" data-slot="calendar-year-picker-trigger" data-calendar-year-trigger aria-haspopup="grid" aria-expanded="false" aria-label="{{ __('def.calendar.choose_year', ['month' => $heading]) }}" @disabled($disabled || $readOnly)><span class="calendar__heading" data-slot="calendar-year-picker-trigger-heading" data-calendar-year-label>{{ $heading }}</span><span class="calendar-year-picker__trigger-indicator" data-slot="calendar-year-picker-trigger-indicator" aria-hidden="true"><x-icon path="sl.linear.alt-arrow-right" /></span></button><button type="button" class="calendar__nav-button" data-calendar-nav="previous" aria-label="{{ __('def.calendar.prev_month') }}" @disabled($disabled || $readOnly)><x-icon path="sl.linear.alt-arrow-left" class="calendar__nav-button-icon" aria-hidden="true" /></button><button type="button" class="calendar__nav-button" data-calendar-nav="next" aria-label="{{ __('def.calendar.next_month') }}" @disabled($disabled || $readOnly)><x-icon path="sl.linear.alt-arrow-right" class="calendar__nav-button-icon" aria-hidden="true" /></button></header>
    <table class="calendar__grid" data-slot="calendar-grid" role="grid" aria-readonly="{{ $readOnly ? 'true' : 'false' }}"><thead class="calendar__grid-header"><tr class="calendar__grid-row">@foreach($weekdays as $weekday)<th class="calendar__header-cell" scope="col">{{ $weekday }}</th>@endforeach</tr></thead><tbody class="calendar__grid-body" data-calendar-grid-body>@for($slot = 0; $slot < 42; $slot++)@php
        $dateObject = $gridStart->modify('+' . $slot . ' days');
        $date = $dateObject->format('Y-m-d');
        $outside = $dateObject->format('Y-m') !== $current->format('Y-m');
        $unavailable = in_array($date, $unavailableDates, true);
        $blocked = $disabled || $unavailable || in_array($date, $disabledDates, true) || ($min && $date < $min) || ($max && $date > $max);
        $chosen = $date === $selectedValue;
    @endphp@if($slot % 7 === 0)<tr class="calendar__grid-row">@endif<td><button type="button" class="calendar__cell" role="gridcell" data-value="{{ $date }}" data-selected="{{ $chosen ? 'true' : 'false' }}" aria-selected="{{ $chosen ? 'true' : 'false' }}" tabindex="{{ !$blocked && ($chosen || (!$selectedValue && !$outside && $dateObject->format('j') === '1')) ? '0' : '-1' }}" @if($outside) data-outside-month="true" @endif @if($date === $today) data-today="true" @endif @if($blocked) disabled data-disabled="true" aria-disabled="true" @endif @if($unavailable) data-unavailable="true" @endif>{{ $dateObject->format('j') }}@if($date === $today)<span class="calendar__cell-indicator" aria-hidden="true"></span>@endif</button></td>@if($slot % 7 === 6)</tr>@endif @endfor</tbody></table>
    <div class="calendar-year-picker__year-grid" data-slot="calendar-year-picker-grid" data-calendar-year-grid role="grid" data-open="false">@foreach(range((int) $current->format('Y') - 5, (int) $current->format('Y') + 6) as $item)<button type="button" class="calendar-year-picker__year-cell" role="gridcell" data-year="{{ $item }}" aria-label="{{ $item }}" aria-selected="{{ $item === (int) $current->format('Y') ? 'true' : 'false' }}" data-selected="{{ $item === (int) $current->format('Y') ? 'true' : 'false' }}" tabindex="{{ $item === (int) $current->format('Y') ? '0' : '-1' }}">{{ $item }}</button>@endforeach</div>
    <input type="hidden" data-calendar-value name="{{ $name }}" value="{{ $selectedValue }}">
</div>
