@php
    // What a selection may run: per row the ids, for the bar every such action of the page once.
    // A list asks for the login once per selection; a queue never runs an elevated action over one.
    $picking = $source ?? $list;
    $bulkOf = static fn ($row): array => array_values(array_filter($row->actions, static fn ($action) => $action instanceof \Flute\Core\Players\Values\QuickAction && $action->bulk && ($source === null || !$action->elevated) && $action->runs()));
    $bulk = [];
    foreach ($picking !== null ? ($items->items ?? []) : [] as $row) {
        foreach ($bulkOf($row) as $action) {
            $bulk[$action->id] ??= $action;
        }
    }
    $noting = $actor->can(\Flute\Core\Moderation\StaffNotes::PERMISSION);
    $narrowed = $query !== '' || $narrow !== [] || $pickedIds !== [];
    foreach ($filters as $filter) {
        $narrowed = $narrowed || $filter->accept($chosen[$filter->key] ?? null) !== $filter->default;
    }
@endphp
{{-- A row of people opens the panel in place; with no panel in the page yet, the first pick redraws the desk ('redraw'). --}}
@if ($view === 'online')
    <div class="staff__bar">
        <h2 class="staff__heading">@t('staff.views.online')</h2>
        <span class="staff__total">{{ $online }}</span>
    </div>
    @forelse ($servers as $entry)
        <div class="staff__server">
            <h3 class="staff__server-name">{{ $entry['server']->name }}</h3>
            @if ($entry['live'])
                <span class="staff__meta">
                    {{ $entry['max'] > 0 ? __('staff.online.slots', ['count' => count($entry['players']), 'max' => $entry['max']]) : count($entry['players']) }}@if ($entry['map']) · {{ $entry['map'] }}@endif
                </span>
            @endif
            @php
                $acts = $serverActions[$loop->index] ?? [];
            @endphp
            @if ($acts !== [])
                {{-- Wide: the first action is a button; narrow: all under "More". --}}
                <span class="staff__server-actions staff__server-actions--wide" hx-disinherit="*" role="group" aria-label="{{ __('staff.online.actions', ['server' => $entry['server']->name]) }}">
                    @include('ui::partials.quick-action', ['action' => $acts[0], 'surface' => \Flute\Core\Servers\ServerCard::ACTIONS_SURFACE,
                        'params' => ['server' => $entry['server']->id], 'class' => 'button button--sm button--tertiary', 'role' => null])
                    @if (count($acts) > 1)
                        <x-quick-actions :surface="\Flute\Core\Servers\ServerCard::ACTIONS_SURFACE" :actions="array_slice($acts, 1)" :params="['server' => $entry['server']->id]"
                            lead menu :label="__('staff.more')" />
                    @endif
                </span>
                <span class="staff__server-actions staff__server-actions--narrow" hx-disinherit="*">
                    <x-quick-actions :surface="\Flute\Core\Servers\ServerCard::ACTIONS_SURFACE" :actions="$acts" :params="['server' => $entry['server']->id]"
                        lead menu :label="__('staff.more')" />
                </span>
            @endif
        </div>
        @if (!$entry['live'])
            <p class="staff__note staff__server-note">@t('staff.online.no_link')</p>
        @elseif ($entry['players'] === [])
            <p class="staff__note staff__server-note">@t('staff.online.empty_server')</p>
        @else
            <ul class="staff-rows">
                @foreach ($entry['players'] as $row)
                    @include('flute::partials.staff.row', [
                        'title' => $row['name'],
                        'face' => ['name' => $row['name'], 'src' => $faces[$row['player']?->id ?? 0]['src'] ?? null],
                        'href' => $row['player'] ? $to(['player' => $row['player']->id, 'server' => $entry['server']->id]) : null,
                        'current' => $row['player'] && $row['player']->id === $playerId && $serverId === $entry['server']->id,
                        'redraw' => !$detailed,
                        'noteKey' => $noting && $row['player'] ? 'player:' . $row['player']->id : null,
                        'noteCount' => $noted[$row['player']?->id ?? 0] ?? 0,
                        'at' => null,
                        'due' => null,
                        'state' => null,
                        'urgent' => false,
                        'aside' => $row['since'] ? \Flute\Core\Moderation\PlayerPanel::duration(time() - $row['since']) : '',
                        'meta' => implode(' · ', array_filter([
                            $row['ping'] !== null ? __('staff.online.ping', ['ms' => $row['ping']]) : null,
                            $row['player'] ? null : __('staff.online.unsaved'),
                        ])),
                    ])
                @endforeach
            </ul>
        @endif
    @empty
        <div class="staff__empty">
            <p class="staff__empty-title">@t('staff.online.none_title')</p>
            <p class="staff__note">@t('staff.online.none_text')</p>
        </div>
    @endforelse
@elseif ($view === 'search')
    <div class="staff__bar">
        <h2 class="staff__heading">{{ __('staff.player.results', ['term' => $find]) }}</h2>
        <a class="staff__quiet" href="{{ $to([], []) }}">@t('staff.player.reset')</a>
    </div>
    @if ($players === [])
        <div class="staff__empty">
            @if (mb_strlen($find) < \Flute\Core\Moderation\PlayerSearch::MIN_LENGTH)
                <p class="staff__empty-title">@t('staff.player.too_short_title')</p>
                <p class="staff__note">@t('staff.player.too_short')</p>
            @else
                <p class="staff__empty-title">@t('staff.player.none_title')</p>
                <p class="staff__note">@t('staff.player.none_text')</p>
            @endif
        </div>
    @else
        <ul class="staff-rows">
            @foreach ($players as $found)
                @include('flute::partials.staff.row', [
                    'title' => \Flute\Core\Moderation\PlayerPanel::name($found),
                    'face' => $faces[$found->id] ?? false,
                    'href' => $to(['player' => $found->id]),
                    'current' => $found->id === $playerId,
                    'redraw' => !$detailed,
                    'noteKey' => $noting ? 'player:' . $found->id : null,
                    'noteCount' => $noted[$found->id] ?? 0,
                    'at' => null,
                    'due' => null,
                    'state' => null,
                    'urgent' => false,
                    'aside' => '',
                    'meta' => $found->lastSeenAt
                        ? __('staff.player.seen', ['when' => carbon($found->lastSeenAt)->diffForHumans()])
                        : __('staff.player.never_seen'),
                ])
            @endforeach
        </ul>
    @endif
@else
    @include('flute::partials.staff.tools')
    @if ($source !== null)
        <a class="button button--sm button--tertiary staff__fresh" data-staff-fresh="{{ __('staff.fresh', ['count' => ':count']) }}" href="{{ $to(['item' => null, 'page' => null]) }}" hidden></a>
    @endif

    @if ($items->items === [])
        <div class="staff__empty">
            @if ($narrowed)
                <p class="staff__empty-title">@t('staff.inbox.empty_filtered')</p>
                <p class="staff__note">{{ __('staff.inbox.empty_filtered_text', ['count' => $counts[$source?->key()] ?? 0]) }}</p>
            @else
                @php
                    $empty = match (true) {
                        $source !== null => 'staff.inbox',
                        $view === 'mine' => 'staff.claim',
                        $team !== null => 'staff.team',
                        $list !== null => 'staff.lists',
                        default => 'staff.activity',
                    };
                @endphp
                <p class="staff__empty-title">@t($empty . '.empty_title')</p>
                <p class="staff__note">@t($empty . '.empty_text')</p>
                @if (in_array($view, ['mine', 'activity'], true) && $sources !== [])
                    <a class="button button--sm button--secondary" href="{{ $to(['view' => 'queue'], []) }}">@t('staff.claim.to_queue')</a>
                @endif
            @endif
        </div>
    @else
        @php
            $withFaces = array_filter(array_column($items->items, 'playerId')) !== [];
        @endphp
        <ul class="staff-rows">
            @foreach ($items->items as $row)
                @php
                    $owner = $origins[$loop->index] ?? null;
                    $author = $team === null ? null : ($authors[$row->staffId ?? 0] ?? null);
                    $who = $author === null && $withFaces ? ($faces[$row->playerId ?? 0] ?? null) : null;
                    $lead = $who !== null && !str_contains(mb_strtolower($row->title), mb_strtolower($who['name']));
                    $said = array_values(array_filter(
                        array_map('trim', explode(' · ', (string) $row->object)),
                        static fn (string $part): bool => $part !== '' && !($lead && $part === $who['name']),
                    ));
                    $by = $source === null ? ($makers[$row->staffId ?? 0]['name'] ?? null) : null;
                    $day = $row->at?->format('d.m.Y');
                    $extra = [];
                    $facts = array_filter($row->facts, 'is_array');
                    foreach ($source === null && $view !== 'mine' ? $facts : [] as $fact) {
                        $value = trim((string) ($fact['value'] ?? ''));
                        $dated = $day !== null && str_contains($value, $day);
                        if ($value !== '' && !$dated && count($extra) < 2 && !in_array($value, [...$said, $row->title, $by, $author['name'] ?? null], true)) {
                            $extra[] = $value;
                        }
                    }
                    // A team row reads «author → staff member»: either name said again among the parts is dropped.
                    $from = $author !== null && $row->author && $row->author !== $author['name'] ? $row->author . ' → ' . $author['name'] : ($author['name'] ?? null);
                    if ($author !== null) {
                        $said = array_values(array_diff($said, array_filter([$author['name'], $row->author])));
                    }
                    $meta = $owner || $author
                        ? implode(' · ', array_filter([$owner ? __($owner->label()) : $from, ...$said, ...$extra]))
                        : implode(' · ', array_filter([...($said !== [] ? $said : [$row->author ? __('staff.item.from', ['author' => $row->author]) : '']), ...$extra]));
                @endphp
                @include('flute::partials.staff.row', [
                    'title' => $lead ? $who['name'] : $row->title,
                    'kind' => $lead ? $row->title : null,
                    'maker' => $by,
                    'hint' => $extra === [] ? null : implode("\n", array_map(static fn (array $fact): string => ($fact['label'] ?? '') . ': ' . ($fact['value'] ?? ''), $facts)),
                    'face' => $author ?? ($withFaces ? ($faces[$row->playerId ?? 0] ?? false) : null),
                    'href' => $to(['item' => $row->id] + ($owner ? ['source' => $owner->key()] : [])),
                    'current' => $selected !== null && $selected->id === $row->id && ($owner === null || $owner === $origin),
                    'at' => $row->at,
                    'aside' => null,
                    'claimer' => $claimers[$row->id] ?? null,
                    'noteKey' => $noting && ($owner ?? $origin) !== null ? 'item:' . ($owner ?? $origin)->key() . ':' . $row->id : null,
                    'noteCount' => $noted[($owner ?? $origin)?->key() . ':' . $row->id] ?? 0,
                    'check' => $picking !== null && $bulkOf($row) !== [] ? ['id' => $row->id, 'actions' => implode(',', array_column($bulkOf($row), 'id'))] : null,
                    'meta' => $meta,
                    'urgent' => $row->urgent,
                    'due' => $row->dueAt,
                    'state' => $row->state,
                    'tone' => $row->tone,
                ])
            @endforeach
        </ul>

        @if ($pages > 1)
            <x-pagination class="staff__pages" size="sm" :page="$page" :totalPages="$pages"
                :href="str_replace('%3Apage', ':page', $to(['page' => ':page', 'item' => null]))" />
        @endif
        @if (count($items->items) > 1)
            <p class="staff__note staff__keys">@t('staff.keys')</p>
        @endif
        @if ($bulk !== [])
            @include('flute::partials.staff.bulk')
        @endif
    @endif
@endif
