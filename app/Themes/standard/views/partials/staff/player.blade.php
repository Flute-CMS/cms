{{-- What is known about the player in the strip above: actions, time, sessions, what modules add, then the game ids. $panel from PlayerPanel::of(). --}}
@php
    $moments = array_filter(['first_seen' => $panel['firstSeen'], 'last_seen' => $panel['lastSeen']]);
    $sections = array_filter($panel['sections'], static fn ($section) => $section->rows !== []);
@endphp
<div class="staff-player">
    @if ($lead ?? false)
        @include('flute::partials.staff.player-actions')
    @endif

    @if ($panel['played'] > 0 || $moments !== [])
    <dl class="staff-facts">
        @if ($panel['played'] > 0)
            <div class="staff-facts__cell">
                <dt class="staff-facts__label">@t('staff.player.played')</dt>
                <dd class="staff-facts__value">{{ \Flute\Core\Moderation\PlayerPanel::duration($panel['played']) }}</dd>
            </div>
        @endif
        @foreach ($moments as $key => $moment)
            <div class="staff-facts__cell">
                <dt class="staff-facts__label">@t('staff.player.' . $key)</dt>
                <dd class="staff-facts__value staff-facts__value--line">
                    <time datetime="{{ $moment->format(DATE_ATOM) }}" title="{{ $moment->format('d.m.Y H:i') }}">{{ carbon($moment)->diffForHumans() }}</time>
                </dd>
            </div>
        @endforeach
    </dl>
    @endif

    @if ($records !== [])
        <x-disclosure :label="__('staff.player.records') . ' · ' . count($records)" open class="staff-player__section" id="staff-open-records">
            <ul class="staff-rows staff-rows--flush" hx-boost="true" hx-target="#staff" hx-select="#staff" hx-swap="morph:outerHTML">
                @foreach ($records as $entry)
                    @include('flute::partials.staff.row', [
                        'title' => $entry['item']->title,
                        'face' => null,
                        'href' => url('staff') . '?' . http_build_query(['view' => 'queue', 'source' => $entry['source']->key(), 'item' => $entry['item']->id]),
                        'plain' => true,
                        'at' => $entry['item']->at,
                        'due' => $entry['item']->dueAt,
                        'urgent' => $entry['item']->urgent,
                        'aside' => null,
                        'meta' => implode(' · ', array_filter([__($entry['source']->label()), $entry['item']->object])),
                        'state' => $entry['item']->state,
                        'tone' => $entry['item']->tone,
                    ])
                @endforeach
            </ul>
        </x-disclosure>
    @endif

    @if ($panel['lines'] !== [])
        <x-card-lines :lines="$panel['lines']" />
    @endif

    @if ($panel['sessions'] !== [])
        <x-disclosure :label="__('staff.player.sessions') . ' · ' . count($panel['sessions'])" open class="staff-player__section">
            <ul class="staff-rows staff-rows--flush">
                @foreach ($panel['sessions'] as $session)
                    @include('flute::partials.staff.row', [
                        'title' => $session['server'],
                        'face' => null,
                        'href' => null,
                        'at' => null,
                        'due' => null,
                        'state' => null,
                        'urgent' => false,
                        'aside' => \Flute\Core\Moderation\PlayerPanel::duration($session['seconds']),
                        'meta' => $session['at']->format('d.m.Y H:i') . ($session['running'] ? ' · ' . __('staff.player.running') : ''),
                    ])
                @endforeach
            </ul>
        </x-disclosure>
    @endif

    @foreach ($sections as $section)
        <x-disclosure :label="__($section->title) . ' · ' . count($section->rows)" open class="staff-player__section">
            <ul class="staff-rows staff-rows--flush" hx-boost="true" hx-target="#staff" hx-select="#staff" hx-swap="morph:outerHTML">
                @foreach ($section->rows as $row)
                    @include('flute::partials.staff.row', [
                        'title' => $row->title,
                        'face' => $row->playerId ? ($faces[$row->playerId] ?? false) : null,
                        'href' => $row->playerId ? $to(['player' => $row->playerId]) : ($row->url ? url($row->url) : null),
                        'plain' => true,
                        'at' => null,
                        'due' => null,
                        'urgent' => false,
                        'aside' => '',
                        'meta' => $row->meta,
                        'state' => $row->chip,
                        'tone' => $row->tone,
                    ])
                @endforeach
            </ul>
            @if ($section->allUrl)
                <a hx-boost="true" hx-target="#staff" hx-select="#staff" hx-swap="morph:outerHTML" class="staff__quiet staff-player__all" href="{{ url($section->allUrl) }}">@t('staff.player.all')</a>
            @endif
        </x-disclosure>
    @endforeach

    @if ($panel['ids'] !== [])
        <section class="staff-item__section">
            <h3 class="staff__subheading">@t('staff.player.ids')</h3>
            <dl class="staff-ids">
                @foreach ($panel['ids'] as $id)
                    <div class="staff-ids__row">
                        <dt class="staff-facts__label">{{ $id['label'] }}</dt>
                        <dd class="staff-ids__value">
                            <button type="button" class="staff-player__copy" data-staff-copy="{{ $id['value'] }}" title="{{ __('staff.player.copy') }}">
                                <span>{{ $id['value'] }}</span><x-icon path="sl.linear.copy" aria-hidden="true" /><span class="staff__sr">@t('staff.player.copy')</span>
                            </button>
                        </dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endif
</div>
