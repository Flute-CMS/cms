@php
    $events = is_array($data['events'] ?? null) ? $data['events'] : [];
@endphp
<div class="fs-calendar__inner">
    @include('sections::partials.head', ['settings' => $settings, 'block' => 'calendar'])
    @if (!empty($data['month']))
        @include('sections::sections.calendar-month', ['month' => $data['month'], 'events' => $events])
    @elseif ($events === [])
        <p class="fs-calendar__empty" data-fs-slot="items">{{ __('sections.catalog.calendar.empty') }}</p>
    @else
        <ol class="fs-calendar__list" data-fs-slot="items">
            @foreach ($events as $event)
                @php
                    $at = carbon($event['starts_at']);
                    $meta = implode(' · ', array_filter([__($event['source']), $event['server']]));
                @endphp
                <li class="fs-calendar__row" data-fs-slot="card">
                    {{-- layout.js rewrites the three texts in the visitor's time zone. --}}
                    <time class="fs-calendar__when" datetime="{{ $event['starts_at'] }}" data-fs-when>
                        <span class="fs-calendar__day" data-fs-when-day>{{ $at->translatedFormat('D, j M') }}</span>
                        <span class="fs-calendar__time" data-fs-when-time>{{ $at->format('H:i') }}</span>
                    </time>
                    <div class="fs-calendar__what">
                        @if (!empty($event['url']))
                            <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" class="fs-calendar__title" href="{{ $event['url'] }}">{{ $event['title'] }}</a>
                        @else
                            <span class="fs-calendar__title">{{ $event['title'] }}</span>
                        @endif
                        @if ($meta !== '')
                            <span class="fs-calendar__meta">{{ $meta }}</span>
                        @endif
                    </div>
                    @if (!empty($event['running']))
                        <span class="fs-calendar__in is-running">{{ __('sections.catalog.calendar.running') }}</span>
                    @else
                        <span class="fs-calendar__in" data-fs-when-in>{{ $at->diffForHumans() }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</div>
