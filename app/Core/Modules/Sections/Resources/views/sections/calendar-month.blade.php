@php
    $first = \Carbon\Carbon::createFromFormat('!Y-m', $month);
    $start = $first->copy()->startOfWeek(\Carbon\CarbonInterface::MONDAY);
    $end = $first->copy()->endOfMonth()->endOfWeek(\Carbon\CarbonInterface::SUNDAY);
    $today = now()->format('Y-m-d');
    $byDay = [];
    foreach ($events as $event) {
        $byDay[carbon($event['starts_at'])->format('Y-m-d')][] = $event;
    }
@endphp
<div class="fs-calendar__month" data-fs-slot="items">
    <p class="fs-calendar__month-title">{{ $first->translatedFormat('F Y') }}</p>
    <div class="fs-calendar__grid" role="grid" aria-label="{{ $first->translatedFormat('F Y') }}">
        @for ($d = $start->copy(); $d->lte($start->copy()->addDays(6)); $d->addDay())
            <span class="fs-calendar__weekday" role="columnheader">{{ $d->translatedFormat('D') }}</span>
        @endfor
        @for ($d = $start->copy(); $d->lte($end); $d->addDay())
            @php($day = $byDay[$d->format('Y-m-d')] ?? [])
            <div @class(['fs-calendar__cell', 'is-out' => $d->month !== $first->month, 'is-today' => $d->format('Y-m-d') === $today, 'is-busy' => $day !== []]) role="gridcell">
                <span class="fs-calendar__date">{{ $d->day }}</span>
                @foreach (array_slice($day, 0, 3) as $event)
                    @if (!empty($event['url']))
                        <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" @class(['fs-calendar__chip', 'is-ended' => !empty($event['ended'])]) href="{{ $event['url'] }}" title="{{ $event['title'] }}">{{ $event['title'] }}</a>
                    @else
                        <span @class(['fs-calendar__chip', 'is-ended' => !empty($event['ended'])]) title="{{ $event['title'] }}">{{ $event['title'] }}</span>
                    @endif
                @endforeach
                @if (count($day) > 3)<span class="fs-calendar__more">+{{ count($day) - 3 }}</span>@endif
            </div>
        @endfor
    </div>
</div>
