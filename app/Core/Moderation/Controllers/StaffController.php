<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Controllers;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\ClaimedRecords;
use Flute\Core\Moderation\Inbox;
use Flute\Core\Moderation\InboxClaims;
use Flute\Core\Moderation\InboxHistory;
use Flute\Core\Moderation\InboxTally;
use Flute\Core\Moderation\OnlineRoster;
use Flute\Core\Moderation\PlayerPanel;
use Flute\Core\Moderation\PlayerRecords;
use Flute\Core\Moderation\PlayerSearch;
use Flute\Core\Moderation\QueueReader;
use Flute\Core\Moderation\StaffDesk;
use Flute\Core\Moderation\StaffNotes;
use Flute\Core\Moderation\StaffRequest;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Moderation\Values\InboxPage;
use Flute\Core\Players\Actor;
use Flute\Core\Players\PlayerAvatars;
use Flute\Core\Players\Values\PanelRow;
use Flute\Core\Players\Values\PanelSection;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Servers\ServerCard;
use Flute\Core\Support\BaseController;

/**
 * Moderation on the site, for people who moderate without entering the panel: the views
 * (queues, who is online, own actions, lists, player lookup), the list of the chosen view
 * and the selected record with the player it is about. Every state is a link: `view`,
 * `source`, `item`, `player`.
 */
final class StaffController extends BaseController
{
    public const PANEL = StaffRequest::PANEL;

    public function __construct(
        private readonly Inbox $inbox,
        private readonly StaffDesk $desk,
        private readonly PlayerSearch $search,
        private readonly OnlineRoster $roster,
        private readonly PlayerPanel $panel,
        private readonly PlayerAvatars $avatars,
        private readonly InboxClaims $claims,
        private readonly ClaimedRecords $claimed,
        private readonly InboxTally $tally,
        private readonly PlayerRecords $records,
        private readonly ServerCard $servers,
        private readonly StaffNotes $notes,
        private readonly InboxHistory $history,
    ) {
    }

    #[Get(uri: '/staff', name: 'staff.index', middleware: ['auth'])]
    public function index(): mixed
    {
        $actor = Actor::fromUser(user()->getCurrentUser());
        $state = $this->inbox->opensFor($actor) ? $this->desk->open(request(), $actor) : null;
        if ($state === null) {
            return $this->errors()->forbidden();
        }

        $me = $state->me();
        $view = $state->view;
        $source = $state->source;
        $claims = $this->claims->active();
        // Resolved only where they are listed: elsewhere the view shows their number alone.
        $working = $view === StaffRequest::MINE ? $this->claimed->of($claims, $actor) : [];

        $read = fn(int $number): ?InboxPage => $this->desk->page($state, $claims, $working, $number);
        $page = $state->page;
        $items = $read($page);
        // The last record of the last page was just decided: step back instead of showing an empty list.
        if ($items !== null && $items->items === [] && $page > 1) {
            $page = max(1, $items->total === null ? $page - 1 : (int) ceil($items->total / StaffRequest::PER_PAGE));
            $items = $read($page);
        }
        $pages = match (true) {
            $items === null => 1,
            $items->total !== null => (int) ceil($items->total / StaffRequest::PER_PAGE),
            default => $page + ( $items->hasMore ? 1 : 0 ),
        };

        ['item' => $selected, 'origin' => $origin, 'implicit' => $implicit, 'gone' => $gone] = $this->desk->select(
            $state,
            $items,
            $working,
        );
        $queue = $view === StaffRequest::MINE ? $origin : $source;
        $holder = $selected === null || $queue === null ? null : $claims->holder($queue->key(), $selected->id);
        if ($holder === $me && $queue !== null) {
            $this->claims->touch($claims, $queue->key(), $selected->id, $me);
        }
        $partial = $state->partial;

        // An explicit player wins over the record's own: a related player opened from the record.
        $asked = $state->player;
        $found =
            $asked > 0 || $selected?->playerId !== null
                ? Player::findByPK($asked > 0 ? $asked : (int) $selected->playerId)
                : null;
        $player = $found instanceof Player ? $found : null;
        // The record is about an account that never got a player: the account itself is shown.
        $author = $player === null && $selected?->userId !== null ? User::findByPK($selected->userId) : null;

        // Notes and the history belong to the record on screen; a player opened from it has only their own notes.
        $record = $selected !== null && $origin !== null && !( $asked > 0 && $player !== null )
            ? [$origin->key(), $selected->id]
            : null;
        $subjects = !$actor->can(StaffNotes::PERMISSION)
            ? null
            : array_filter([
                StaffNotes::ITEM => $record === null ? null : StaffNotes::itemKey(...$record),
                StaffNotes::PLAYER => $player === null ? null : (string) $player->id,
            ]);
        $notes = $subjects ? $this->notes->rows($subjects) : [];
        $history = $record === null ? null : $this->history->of(...$record);
        // A move between records shows one claim at most: the holder alone is looked up.
        $people = $this->claims->people(array_values(array_unique([
            ...( $partial ? array_filter([$holder]) : $claims->userIds() ),
            ...StaffNotes::authors($notes),
            ...array_filter(array_column($history ?? [], 'actor')),
        ])));

        $here = $state->here(
            $state->shown()?->key() ?? ( $implicit ? null : $origin?->key() ),
            $implicit ? null : $selected?->id,
            $page,
        );

        // That move redraws the panel alone: the views and the list stay as they are.
        $servers = $view === StaffRequest::ONLINE && !$partial ? $this->roster->servers() : [];
        $players = $view === StaffRequest::SEARCH && !$partial ? $this->search->find($state->find) : [];
        $panel = $player === null ? null : $this->panel->of($player, $actor);
        $listed = $partial ? [] : $items->items ?? [];

        $shown = [
            'to' => static fn(array $change = [], ?array $base = null): string => (
                url('staff') . '?' . http_build_query(StaffRequest::clean($change + ( $base ?? $here )))
            ),
            'view' => $view,
            'source' => $source,
            'origin' => $origin,
            'queue' => $queue,
            'gone' => $gone,
            'claim' => $holder === null
                ? null
                : ['mine' => $holder === $me] + ( $people[$holder] ?? ['name' => '', 'src' => null] ),
            'page' => $page,
            'perPage' => StaffRequest::PER_PAGE,
            'tab' => $state->tab,
            'steps' => QueueReader::neighbours(
                $view === StaffRequest::MINE ? [] : $items->items ?? [],
                $selected?->id,
                $page,
                $pages,
                $read,
            ),
            'items' => $items,
            'selected' => $selected,
            'standalone' => $asked > 0 || $items === null,
            'serverId' => $state->serverId,
            'panel' => $panel,
            'author' => $author instanceof User ? $author : null,
            'notes' => $subjects ? ['subjects' => $subjects, 'rows' => $notes] : null,
            'history' => $history,
            'people' => $people,
            'actor' => $actor,
            // Other waiting records about the same player; the one on screen is not repeated.
            'records' => $player === null
                ? []
                : $this->records->of(
                    $player->id,
                    $actor,
                    $asked > 0 || $queue === null || $selected === null ? null : [$queue->key(), $selected->id],
                ),
            'faces' => $this->avatars->of([
                ...array_map(static fn(InboxItem $item): int => (int) $item->playerId, $listed),
                ...array_map(static fn(Player $one): int => $one->id, $players),
                ...array_merge(...array_map(static fn(array $server): array => array_map(
                    static fn(array $row): int => (int) $row['player']?->id,
                    $server['players'],
                ), $servers)),
                ...( $selected === null || $asked > 0 ? [] : $selected->evidencePlayerIds() ),
                (int) $player?->id,
                ...array_merge(...array_map(static fn(PanelSection $section): array => array_map(
                    static fn(PanelRow $row): int => (int) $row->playerId,
                    $section->rows,
                ), $panel['sections'] ?? [])),
            ]),
        ];
        if ($partial) {
            return response()->make((string) view('flute::pages.staff.panel', $shown), 200, [
                'X-Robots-Tag' => 'noindex',
            ]);
        }

        $tally = $this->tally->tally($actor);
        $authors = $this->desk->authors($state, $listed);

        breadcrumb()->add(__('def.home'), (string) url('/'))->add(__('staff.title'));

        return view(
            'flute::pages.staff.index',
            $shown
            + [
                'sources' => $state->sources,
                'origins' => array_column($working, 'source'),
                'working' => $view === StaffRequest::MINE ? count($working) : $this->claimed->count($claims, $actor),
                'everyones' => $state->everyones,
                // Records of this queue a colleague is working: left out of the list unless asked for.
                'foreign' =>
                    $source === null || $state->everyones || $state->picked !== []
                        ? 0
                        : count($claims->foreign($source->key(), $me)),
                'claimers' => $source === null
                    ? []
                    : array_map(
                        static fn(int $id): array => (
                            ['mine' => $id === $me] + ( $people[$id] ?? ['name' => '', 'src' => null] )
                        ),
                        array_filter(array_combine(
                            array_column($listed, 'id'),
                            array_map(static fn(InboxItem $item): ?int => $claims->holder(
                                $source->key(),
                                $item->id,
                            ), $listed),
                        )),
                    ),
                'noted' => $subjects === null
                    ? []
                    : $this->noted($view, $listed, $origin?->key(), $working, $players, $servers),
                'counts' => $tally['counts'],
                'overdue' => $tally['overdue'],
                'activities' => $state->activities,
                'activity' => $state->activity,
                'teams' => $state->teams,
                'team' => $state->team,
                'lists' => $state->lists,
                'list' => $state->list,
                'staff' => $state->staff,
                'authors' => $authors['people'],
                'makers' => $state->team !== null
                    ? []
                    : $this->claims->people(array_values(array_unique(array_filter(array_map(
                        static fn(InboxItem $item): int => (int) $item->staffId,
                        $listed,
                    ))))),
                'members' => $authors['members'],
                'online' => $this->roster->count(),
                'servers' => $servers,
                'deskActions' => $this->desk->actions($actor),
                'serverActions' => array_map(fn(array $entry): array => array_column(
                    $this->servers->runnable($entry['server'], $actor),
                    'action',
                ), $servers),
                'find' => $state->find,
                'players' => $players,
                'filters' => $this->desk->filters($state),
                'chosen' => $state->filters,
                'narrow' => $state->only,
                'newest' => $state->newest,
                'query' => $state->query,
                'pickedIds' => $state->picked,
                'pages' => $pages,
                'implicit' => $implicit,
                'playerId' => $player === null ? 0 : $player->id,
            ],
        );
    }

    /**
     * Note counts of what the list shows, in one read: records by `source:id`, players by id.
     *
     * @param list<InboxItem> $listed
     * @param list<array{source: \Flute\Core\Moderation\Contracts\InboxSource, item: InboxItem}> $working
     * @param list<Player> $players
     * @param list<array{players: list<array{player: ?Player}>}> $servers
     * @return array<string, int>
     */
    private function noted(
        string $view,
        array $listed,
        ?string $origin,
        array $working,
        array $players,
        array $servers,
    ): array {
        if ($view === StaffRequest::ONLINE || $view === StaffRequest::SEARCH) {
            $ids = array_map(static fn(Player $one): string => (string) $one->id, [
                ...$players,
                ...array_filter(array_merge(...array_map(static fn(array $server): array => array_column(
                    $server['players'],
                    'player',
                ), $servers))),
            ]);

            return $this->notes->counts(StaffNotes::PLAYER, $ids);
        }

        $keys = [];
        foreach ($listed as $index => $item) {
            $key = $view === StaffRequest::MINE ? $working[$index]['source']->key() : $origin;
            if ($key !== null) {
                $keys[] = StaffNotes::itemKey($key, $item->id);
            }
        }

        return $this->notes->counts(StaffNotes::ITEM, $keys);
    }
}
