<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use Flute\Core\Moderation\Contracts\InboxSource;
use Flute\Core\Moderation\Contracts\ListsStaff;
use Flute\Core\Moderation\Contracts\StaffActivitySource;
use Flute\Core\Moderation\Contracts\StaffDeskAction;
use Flute\Core\Moderation\Contracts\StaffListSource;
use Flute\Core\Moderation\Values\ClaimSet;
use Flute\Core\Moderation\Values\InboxFilter;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Moderation\Values\InboxPage;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;

/**
 * Reads the moderation page for one request: which view and feed the address names,
 * the page of its records, and the record to open.
 */
final class StaffDesk
{
    private const PICKED_MAX = 50;

    public function __construct(
        private readonly Inbox $inbox,
        private readonly QueueReader $queues,
        private readonly StaffLists $lists,
        private readonly InboxClaims $claims,
        private readonly InboxTally $tally,
        private readonly SurfaceRegistry $registry,
    ) {
    }

    /** @return list<QuickAction> the header buttons modules give this actor, by `order`; a throwing one is left out */
    public function actions(Actor $actor): array
    {
        $can = static fn(string $permission): bool => $actor->can($permission);
        $actions = [];
        foreach ($this->registry->providersAs(
            SurfaceKeys::STAFF_DESK_ACTION,
            StaffDeskAction::class,
            $can,
        ) as $provider) {
            $action = $this->inbox->guard($provider, static fn(): ?QuickAction => $provider->action($actor), null);
            if ($action instanceof QuickAction) {
                $actions[] = $action;
            }
        }
        usort($actions, static fn(QuickAction $a, QuickAction $b): int => $a->order <=> $b->order);

        return $actions;
    }

    /** Null when the address names a view or a feed this actor has no right to. */
    public function open(FluteRequest $request, Actor $actor): ?StaffRequest
    {
        $sources = $this->ranked($this->inbox->sources($actor), $actor);
        $activities = $this->inbox->activitySources($actor);
        $teams = $this->inbox->teamSources($actor);
        $lists = $this->inbox->listSources($actor);
        $asked = $request->input('view');
        if ($asked === StaffRequest::TEAM && $teams === []) {
            return null;
        }

        $find = trim(self::text($request, 'find'));
        $view = match (true) {
            $find !== '' => StaffRequest::SEARCH,
            $asked === StaffRequest::TEAM => StaffRequest::TEAM,
            $asked === StaffRequest::LISTS && $lists !== [] => StaffRequest::LISTS,
            $asked === StaffRequest::MINE && $sources !== [] => StaffRequest::MINE,
            $asked === StaffRequest::ONLINE || $sources === [] && $activities === [] => StaffRequest::ONLINE,
            $asked === StaffRequest::ACTIVITY && $activities !== [] || $sources === [] => StaffRequest::ACTIVITY,
            default => StaffRequest::QUEUE,
        };
        $key = self::text($request, 'source');
        $shown = self::pick(match ($view) {
            StaffRequest::QUEUE => $sources,
            StaffRequest::ACTIVITY => $activities,
            StaffRequest::TEAM => $teams,
            StaffRequest::LISTS => $lists,
            default => [],
        }, $key);
        // A feed that exists but is not this actor's is refused, never swapped for another one.
        $own = in_array($view, [StaffRequest::MINE, StaffRequest::SEARCH], true) || $shown?->key() === $key;
        if ($key !== '' && !$own && $this->inbox->knows($key)) {
            return null;
        }

        $source = $shown instanceof InboxSource ? $shown : null;
        $team = $view === StaffRequest::TEAM && $shown instanceof StaffActivitySource ? $shown : null;

        return new StaffRequest(
            actor: $actor,
            view: $view,
            sources: $sources,
            activities: $activities,
            teams: $teams,
            lists: $lists,
            source: $source,
            activity: $view === StaffRequest::ACTIVITY && $shown instanceof StaffActivitySource ? $shown : null,
            team: $team,
            list: $shown instanceof StaffListSource ? $shown : null,
            key: $key,
            itemId: self::text($request, 'item'),
            staff: $team === null ? 0 : max(0, (int) $request->input('staff', 0)),
            find: $find,
            filters: array_map('strval', array_filter((array) $request->input('f', []), 'is_scalar')),
            only: array_values(array_intersect(
                [QueueReader::ONLY_URGENT, QueueReader::ONLY_OVERDUE],
                array_keys(array_filter((array) $request->input('only', []))),
            )),
            newest: $request->input('sort') === 'new',
            query: trim(self::text($request, 'q')),
            page: max(1, (int) $request->input('page', 1)),
            everyones: $request->input('claims') === 'all',
            picked: $source === null
                ? []
                : array_slice(
                    array_values(array_unique(array_filter(explode(',', self::text($request, 'picked'))))),
                    0,
                    self::PICKED_MAX,
                ),
            player: max(0, (int) $request->input('player', 0)),
            serverId: (int) $request->input('server', 0),
            partial: $request->headers->get('HX-Target') === StaffRequest::PANEL,
            tab: in_array($request->headers->get('X-Staff-Tab'), StaffRequest::TABS, true)
                ? (string) $request->headers->get('X-Staff-Tab')
                : StaffRequest::TABS[0],
        );
    }

    /**
     * One page of the feed on screen; null for a view that lists players, not records.
     *
     * @param list<array{source: InboxSource, item: InboxItem}> $working the actor's own records, for "in my work"
     */
    public function page(StaffRequest $state, ClaimSet $claims, array $working, int $number): ?InboxPage
    {
        $actor = $state->actor;
        $plain = static fn(string $key): InboxQuery => new InboxQuery(
            $actor,
            $key,
            page: $number,
            perPage: StaffRequest::PER_PAGE,
        );

        return match (true) {
            $state->source !== null && $state->picked !== [] => $this->picked($state, $number),
            $state->source !== null => $this->queues->arranged(
                new InboxQuery(
                    $actor,
                    $state->source->key(),
                    $state->filters,
                    $state->query,
                    $number,
                    StaffRequest::PER_PAGE,
                ),
                $state->only,
                $state->newest,
                hidden: $state->everyones ? [] : $claims->foreign($state->source->key(), $state->me()),
            ),
            $state->view === StaffRequest::MINE => new InboxPage(array_column($working, 'item'), count($working)),
            $state->team !== null => $this->inbox->team(
                $state->team->key(),
                $plain($state->team->key()),
                $state->staff > 0 ? $state->staff : null,
            ),
            $state->activity !== null => $this->inbox->activity(
                $state->activity->key(),
                $plain($state->activity->key()),
            ),
            $state->list !== null => $this->lists->page($plain($state->list->key())->withFilters($state->filters)),
            default => null,
        };
    }

    /** @return list<InboxFilter> what the queue or the list on screen can be narrowed by */
    public function filters(StaffRequest $state): array
    {
        return match (true) {
            $state->source !== null => $this->inbox->filters($state->source->key(), $state->actor),
            $state->list !== null => $this->lists->filters($state->list->key(), $state->actor),
            default => [],
        };
    }

    /**
     * The record to open and the feed it belongs to. `gone` = the address names a record
     * that is no longer there; `implicit` = nobody picked it, the first one stands in.
     *
     * @param list<array{source: InboxSource, item: InboxItem}> $working
     * @return array{item: ?InboxItem, origin: InboxSource|StaffListSource|null, implicit: bool, gone: bool}
     */
    public function select(StaffRequest $state, ?InboxPage $items, array $working): array
    {
        $origin = $state->source ?? $state->list;
        $id = $state->itemId;
        $selected = match (true) {
            $id === '' || $state->view === StaffRequest::MINE => null,
            $state->source !== null => $this->inbox->item($state->source->key(), $id, $state->actor),
            $state->list !== null => $this->lists->item($state->list->key(), $id, $state->actor),
            default => $items?->find($id),
        };
        $gone = $selected === null && $id !== '' && $origin !== null;
        $implicit = $id === '' && $state->shown() !== null && ( $items->items ?? [] ) !== [];
        if ($implicit) {
            // A list row may be lighter than the record: the one that stands in is read in full.
            $first = $items->items[0];
            $selected =
                match (true) {
                    $state->source !== null => $this->inbox->item($state->source->key(), $first->id, $state->actor),
                    $state->list !== null => $this->lists->item($state->list->key(), $first->id, $state->actor),
                    default => null,
                } ?? $first;
        }
        if ($state->view === StaffRequest::MINE && $working !== []) {
            $picked = array_values(array_filter(
                $working,
                static fn(array $entry): bool => $entry['item']->id === $id && $entry['source']->key() === $state->key,
            ));
            $implicit = $picked === [];
            ['source' => $origin, 'item' => $selected] = $picked[0] ?? $working[0];
        }

        return ['item' => $selected, 'origin' => $origin, 'implicit' => $implicit, 'gone' => $gone];
    }

    /**
     * Staff members of a team feed: the faces of those on the page and the choices of the
     * member filter — everyone the source names, else those on the feed's first page.
     *
     * @param list<InboxItem> $listed
     * @return array{people: array<int, array{name: string, src: string}>, members: array<int, string>}
     */
    public function authors(StaffRequest $state, array $listed): array
    {
        $team = $state->team;
        if ($team === null) {
            return ['people' => [], 'members' => []];
        }
        $ids = static fn(array $items): array => array_map(
            static fn(InboxItem $item): int => (int) $item->staffId,
            $items,
        );
        $known = $team instanceof ListsStaff
            ? $this->inbox->guard($team, static fn(): array => $team->staff($state->actor), [])
            : null;
        $first = $known !== null
            ? []
            : $this->inbox->team(
                $team->key(),
                new InboxQuery($state->actor, $team->key(), perPage: StaffRequest::PER_PAGE),
            )->items;
        $people = $this->claims->people(array_values(array_unique(array_filter([
            $state->staff,
            ...$ids($listed),
            ...$ids($first),
        ]))));

        return [
            'people' => $people,
            'members' => $known ?? array_map(static fn(array $one): string => $one['name'], $people),
        ];
    }

    /**
     * @param list<InboxSource> $sources
     * @return list<InboxSource>
     */
    private function ranked(array $sources, Actor $actor): array
    {
        if ($sources === []) {
            return [];
        }
        ['counts' => $counts, 'overdue' => $overdue] = $this->tally->tally($actor);
        usort(
            $sources,
            static fn(InboxSource $a, InboxSource $b): int => (
                [( $counts[$a->key()] ?? 0 ) === 0, -( $overdue[$a->key()] ?? 0 ), -( $counts[$a->key()] ?? 0 )] <=> [
                    ( $counts[$b->key()] ?? 0 ) === 0,
                    -( $overdue[$b->key()] ?? 0 ),
                    -( $counts[$b->key()] ?? 0 ),
                ]
            ),
        );

        return $sources;
    }

    private function picked(StaffRequest $state, int $number): InboxPage
    {
        $items = [];
        foreach ($state->picked as $id) {
            $item = $state->source === null ? null : $this->inbox->item($state->source->key(), $id, $state->actor);
            if ($item !== null) {
                $items[] = $item;
            }
        }

        return new InboxPage(
            array_slice($items, ( $number - 1 ) * StaffRequest::PER_PAGE, StaffRequest::PER_PAGE),
            count($items),
        );
    }

    /** A parameter sent as an array (`?item[]=x`) reads as empty. */
    private static function text(FluteRequest $request, string $key): string
    {
        $value = $request->input($key, '');

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @template S of InboxSource|StaffActivitySource|StaffListSource
     * @param list<S> $sources
     * @return ?S
     */
    private static function pick(array $sources, string $key): ?object
    {
        foreach ($sources as $source) {
            if ($source->key() === $key) {
                return $source;
            }
        }

        return $sources[0] ?? null;
    }
}
