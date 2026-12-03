{{-- What happened to the record, newest first: $history from InboxHistory::of(), $people = who did it. --}}
@if ($history === [])
    <p class="staff__note">@t('staff.history.empty')</p>
@else
    <ul class="staff-rows staff-rows--flush">
        @foreach ($history as $event)
            @php
                $by = $people[$event['actor']] ?? null;
                $what = match ($event['event']) {
                    \Flute\Core\Moderation\InboxHistory::TAKEN => __('staff.history.taken'),
                    \Flute\Core\Moderation\InboxHistory::RELEASED => __('staff.history.released'),
                    \Flute\Core\Moderation\InboxHistory::TAKEN_OVER => __('staff.history.taken_over'),
                    \Flute\Core\Moderation\InboxHistory::NOTE => __('staff.history.note'),
                    default => __('staff.history.action', ['action' => __((string) $event['label'])]),
                };
            @endphp
            @include('flute::partials.staff.row', [
                'title' => $what,
                'face' => $by ?? false,
                'href' => null,
                'at' => $event['at'],
                'due' => null,
                'state' => null,
                'urgent' => false,
                'aside' => carbon($event['at'])->diffForHumans(),
                'claimer' => null,
                'check' => null,
                'meta' => $by['name'] ?? __('staff.history.someone'),
            ])
        @endforeach
    </ul>
@endif
