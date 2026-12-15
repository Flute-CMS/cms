<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Inbox\Pages;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\BulkAction;
use Flute\Admin\UI\Table\Column;
use Flute\Admin\UI\Table\Filter;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Moderation\Contracts\HasDocs;
use Flute\Core\Moderation\Inbox;
use Flute\Core\Moderation\InboxClaims;
use Flute\Core\Moderation\InboxDenied;
use Flute\Core\Moderation\Values\InboxFilter;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Moderation\Values\InboxPage as InboxItems;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\QuickAction;

/**
 * The one moderation queue: each source's items as tabs of a single list, with access decided per source.
 */
final class InboxPage extends Page
{
    private const TABLE = 'inbox-table';

    /** Prefix of an action that runs over the selected rows. */
    private const BULK = 'bulk.';
    private const CLAIM = 'claim';
    private const OPEN = 'openItem';

    /** The inbox opened on one queue, for a module that gives its queue a sidebar row. */
    public static function queueHref(string $source): string
    {
        return '/admin/inbox?' . http_build_query([self::TABLE . '_filters' => ['source' => $source]]);
    }

    public function title(): ?string
    {
        return 'admin-inbox.title';
    }

    public function schema(PageContext $ctx): Schema
    {
        $inbox = app(Inbox::class);
        $actor = self::actor();
        $can = self::gate($ctx);

        $sources = $inbox->sources($actor, $can);
        $picked = (string) (
            TableState::fromQuery($ctx->all(), self::TABLE, [], ['source'])->filters()['source'] ?? ''
        );
        $source = $inbox->source($picked, $actor, $can);
        // A queue that exists but is not this viewer's is refused, never swapped for one of theirs.
        $foreign = $source === null && $picked !== '' && $inbox->knows($picked);
        $components = [
            Component::make('page-header', 'inbox-header')
                ->props([
                    // Opened on one queue from its sidebar row, the heading names that queue as the row and breadcrumb do.
                    'title' => $source?->label() ?? 'admin-inbox.title',
                    'description' => 'admin-inbox.description',
                    'icon' => 'sl.linear.inbox',
                    'docs' => $source instanceof HasDocs ? $source->docs() : 'users/inbox',
                ])
                ->child(Component::make('button', 'inbox-desk')->props([
                    'label' => 'admin-inbox.open_desk',
                    'href' => (string) url('staff'),
                    'icon' => 'sl.linear.arrow-right-up',
                    'variant' => 'secondary',
                ])),
        ];

        if ($sources === [] || $foreign) {
            $state = match (true) {
                $sources !== [] => 'foreign',
                $inbox->registered() => 'no_access',
                default => 'no_sources',
            };
            $empty = Component::make('empty-state', 'inbox-empty')->props([
                'title' => 'admin-inbox.empty.' . $state . '_title',
                'description' => 'admin-inbox.empty.' . $state . '_text',
                'icon' => $state === 'no_sources' ? 'sl.linear.inbox' : 'sl.linear.lock-keyhole',
            ]);
            $components[] = match (true) {
                $state === 'foreign' => $empty->child(Component::make('link', 'inbox-mine')->props([
                    'label' => 'admin-inbox.empty.foreign_back',
                    'href' => url('/admin/inbox'),
                    'icon' => 'sl.linear.arrow-left',
                    'variant' => 'secondary',
                ])),
                $state === 'no_sources' && $ctx->can('admin.boss') => $empty->child(Component::make(
                    'link',
                    'inbox-catalog',
                )->props([
                    'label' => 'admin-inbox.empty.no_sources_action',
                    'href' => url('/admin/marketplace'),
                    'icon' => 'sl.linear.widget-add',
                    'variant' => 'secondary',
                ])),
                default => $empty,
            };

            return Schema::make($components);
        }

        $counts = count($sources) > 1 ? $inbox->counts($actor, $can) : [];
        $overdue = count($sources) > 1 ? $inbox->overdue($actor, $can) : [];
        // Ranked as on the staff workplace: overdue work first, then the busiest queue; an empty one never opens by default.
        $rank = static fn($one): array => [
            ( $counts[$one->key()] ?? 0 ) === 0,
            -( $overdue[$one->key()] ?? 0 ),
            -( $counts[$one->key()] ?? 0 ),
        ];
        usort($sources, static fn($a, $b): int => $rank($a) <=> $rank($b));

        $source ??= $sources[0];
        $key = $source->key();
        $filters = $inbox->filters($key, $actor, $can);

        $state = TableState::fromQuery(
            $ctx->all(),
            self::TABLE,
            [],
            ['source', self::CLAIM, ...array_map(static fn(InboxFilter $f): string => 'f_' . $f->key, $filters)],
        );
        $chosen = [];
        foreach ($filters as $filter) {
            $chosen[$filter->key] = (string) ( $state->filters()['f_' . $filter->key] ?? '' );
        }

        // Who works what: the same claims as on the site workplace, shown and filtered by here.
        $claims = app(InboxClaims::class);
        $held = $claims->active();
        $inWork = $held->in($key);
        $whose = (string) ( $state->filters()[self::CLAIM] ?? '' );
        $me = (int) $actor->id();
        $ids = array_map(
            'strval',
            array_keys(
                $whose === 'mine' ? array_filter($inWork, static fn(int $holder): bool => $holder === $me) : $inWork,
            ),
        );
        if ($whose === 'taken' || $whose === 'mine') {
            // ponytail: records in work are few, so they are fetched one by one and not paged.
            $items = array_values(array_filter(array_map(static fn(string $id): ?InboxItem => $inbox->item(
                $key,
                $id,
                $actor,
                $can,
            ), $ids)));
            $page = new InboxItems($items, count($items));
        } else {
            $page = $inbox->page(
                new InboxQuery(
                    $actor,
                    $key,
                    $chosen,
                    $state->search(),
                    $state->page(),
                    $state->perPage(),
                    $whose === 'free' ? $ids : [],
                ),
                $can,
            );
            if ($whose === 'free') {
                // A source that ignored the exclusion still gets its taken records left out of the page.
                $page = new InboxItems(
                    array_values(array_filter(
                        $page->items,
                        static fn(InboxItem $item): bool => !in_array($item->id, $ids, true),
                    )),
                    $page->total,
                    $page->hasMore,
                );
            }
        }
        $people = $claims->people(array_values(array_unique($inWork)));
        $rows = array_map(
            static fn(InboxItem $item): array => (
                self::row($key, $item) + ['claim' => $people[$held->holder($key, $item->id) ?? 0]['name'] ?? '—']
            ),
            $page->items,
        );

        $tabs = [];
        foreach ($sources as $index => $one) {
            // An empty queue gets no tab: a strip of empty queues hides the ones with work.
            if (( $counts[$one->key()] ?? 0 ) > 0 || $one->key() === $key) {
                $tabs[] = [
                    'value' => $index === 0 ? '' : $one->key(),
                    'label' => $one->label(),
                    'count' => ( $counts[$one->key()] ?? 0 ) > 0 ? $counts[$one->key()] : null,
                ];
            }
        }
        if (count($tabs) > 1) {
            $components[] = Component::make('list-tabs', 'inbox-tabs')->props([
                'table' => self::TABLE,
                'filter' => 'source',
                'tabs' => $tabs,
            ]);
        }

        [$rowActions, $bulkActions] = self::tableActions($page->items);

        $components[] = Table::make(self::TABLE)
            ->columns([
                Column::make('title', 'admin-inbox.columns.item')->view('admin::ui.cells.title-desc'),
                Column::make('author', 'admin-inbox.columns.author')->view('admin::ui.cells.one-line'),
                Column::make('state', 'admin-inbox.columns.state')->view('admin::ui.cells.player-tone'),
                Column::make('claim', 'admin-inbox.columns.claim'),
                Column::make('age', 'admin-inbox.columns.age')->align('right')->view('admin::ui.cells.muted-date'),
            ])
            ->filters([
                ...array_map(self::filter(...), $filters),
                Filter::make(self::CLAIM, __('admin-inbox.columns.claim'))->options([
                    'free' => __('admin-inbox.claim.free'),
                    'taken' => __('admin-inbox.claim.taken'),
                    'mine' => __('admin-inbox.claim.mine'),
                ]),
            ])
            ->searchable(['title'])
            ->selectable($bulkActions !== [])
            ->rowActions($rowActions)
            ->bulkActions($bulkActions)
            ->state($state)
            ->rows($rows)
            ->total($page->total ?? ( $state->offset() + count($rows) + ( $page->hasMore ? 1 : 0 ) ))
            ->emptyText('admin-inbox.empty.items')
            ->prop('compact', true)
            ->prop('viewFilter', 'source');

        return Schema::make($components);
    }

    /**
     * Only what the addressed item offers this viewer becomes an action of the request:
     * a name the item does not carry is not registered at all.
     */
    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();
        $inbox = app(Inbox::class);
        $actor = self::actor();
        $can = self::gate($ctx);

        $name = (string) $ctx->input('_action', '');
        if (str_starts_with($name, self::BULK)) {
            $action = substr($name, strlen(self::BULK));

            return $registry->register(ActionDescriptor::make($name)->handler(static function (PageContext $c) use (
                $inbox,
                $actor,
                $can,
                $action,
            ): ActionResult {
                $ids = [];
                $source = '';
                foreach ((array) $c->input('selected', []) as $ref) {
                    [$key, $id] = self::ref($ref);
                    $source = $source === '' ? $key : $source;
                    if ($id !== '' && $key === $source) {
                        $ids[] = $id;
                    }
                }
                if ($ids === []) {
                    return ActionResult::make()->toast(__('admin-inbox.none_selected'), 'info');
                }

                $report = $inbox->bulk($source, $ids, $action, $actor, request(), $can);

                return ActionResult::make()
                    ->toast(
                        __('admin-inbox.bulk_done', [':done' => $report['done'], ':skipped' => $report['skipped']]),
                        $report['done'] > 0 ? 'success' : 'info',
                    )
                    ->reload(self::TABLE);
            }));
        }

        [$source, $id] = self::ref($ctx->input('id'));
        if ($name === self::OPEN) {
            return $registry->register(ActionDescriptor::make(self::OPEN)->handler(static fn(): ActionResult => ActionResult::make()->location(self::deskHref(
                $source,
                $id,
            ))));
        }
        foreach ($inbox->item($source, $id, $actor, $can)->actions ?? [] as $action) {
            if (!$action instanceof QuickAction || !self::inRow($action) || $registry->has($action->id)) {
                continue;
            }

            $registry->register(ActionDescriptor::make($action->id)
                ->requiresElevation($action->elevated)
                ->handler(static function () use ($inbox, $actor, $can, $source, $id, $action): ActionResult {
                    try {
                        $outcome = $inbox->run($source, $id, $action->id, $actor, request(), $can);
                    } catch (InboxDenied) {
                        return ActionResult::make()->toast(__('admin-inbox.gone'), 'error')->reload(self::TABLE);
                    }
                    if ($outcome instanceof ActionResult) {
                        return $outcome;
                    }

                    return ActionResult::make()
                        ->toast(is_string($outcome) && $outcome !== '' ? $outcome : __('admin-inbox.done'))
                        ->reload(self::TABLE);
                }));
        }

        return $registry;
    }

    /**
     * Row and bulk actions of the page: the union of what its items offer, each shown
     * only on the rows that carry it.
     *
     * @param list<InboxItem> $items
     * @return array{list<RowAction>, list<BulkAction>}
     */
    private static function tableActions(array $items): array
    {
        $row = [];
        $bulk = [];
        foreach ($items as $item) {
            foreach ($item->actions as $action) {
                if (!$action instanceof QuickAction || !self::inRow($action) || isset($row[$action->id])) {
                    continue;
                }

                $id = $action->id;
                $one = RowAction::make($id, __($action->label))->visibleWhen(static fn(array $r): bool => in_array(
                    $id,
                    (array) ( $r['_actions'] ?? [] ),
                    true,
                ));
                $many = BulkAction::make(self::BULK . $id, __($action->label));
                if ($action->variant === 'danger') {
                    $one->color('danger');
                    $many->color('danger');
                }
                if ($action->confirm !== null) {
                    $one->confirmText(__($action->confirm));
                }
                $many->confirmText(__($action->confirm ?? 'def.are_you_sure'));

                $row[$id] = $one;
                if ($action->bulk && !$action->elevated) {
                    $bulk[$id] = $many;
                }
            }
        }

        // Opening the record leads; decisions wait in the row menu, so a quick dismiss is never the obvious click.
        $open = RowAction::make(self::OPEN, __('def.open'))->icon('sl.linear.arrow-right-up')->inline();

        return [[$open, ...array_values($row)], array_values($bulk)];
    }

    /** A table row posts at once: an action that asks for input or leads elsewhere lives behind the item's link. */
    private static function inRow(QuickAction $action): bool
    {
        return $action->runs() && $action->fields === [];
    }

    /** @return array<string, mixed> */
    private static function row(string $source, InboxItem $item): array
    {
        $parts = array_values(array_filter([
            $item->urgent ? __('admin-inbox.urgent') : null,
            $item->overdue() ? __('staff.overdue') : null,
            $item->state ?? __('admin-inbox.waiting'),
        ]));
        $label = implode(' · ', [$parts[0] ?? '', ...array_map(mb_strtolower(...), array_slice($parts, 1))]);

        return [
            'id' => $source . ':' . $item->id,
            'title' => $item->title,
            'desc' => $item->object,
            'author' => (string) $item->author,
            // Every record in a queue waits for someone: the column is never blank, urgency rides beside the state.
            'state' => [
                'label' => $label,
                'tone' => match (true) {
                    $item->urgent => 'danger',
                    $item->overdue() => 'warning',
                    $item->state !== null => $item->tone,
                    default => 'muted',
                },
            ],
            'age' => $item->at !== null ? carbon($item->at)->diffForHumans() : '',
            // The record itself, with its text and every decision, lives on the staff workplace.
            '_href' => self::deskHref($source, $item->id),
            '_actions' => array_map(
                static fn(QuickAction $a): string => $a->id,
                array_filter($item->actions, static fn(mixed $a): bool => $a instanceof QuickAction),
            ),
        ];
    }

    /**
     * A filter with a default shows that default as its "nothing picked" choice: the
     * source applies it whenever the value is empty.
     */
    private static function filter(InboxFilter $filter): Filter
    {
        if ($filter->type === InboxFilter::TOGGLE) {
            return Filter::yesNo('f_' . $filter->key, __($filter->label));
        }

        $control = Filter::make('f_' . $filter->key, __($filter->label));

        $options = array_map(static fn(string $label): string => __($label), $filter->options);
        if ($filter->default !== null && isset($options[$filter->default])) {
            $control->emptyLabel($options[$filter->default]);
            unset($options[$filter->default]);
        }

        return $control->options($options);
    }

    private static function deskHref(string $source, string $id): string
    {
        return url('staff') . '?' . http_build_query(['view' => 'queue', 'source' => $source, 'item' => $id]);
    }

    /** @return array{string, string} source key and item id of a row reference */
    private static function ref(mixed $ref): array
    {
        $parts = is_string($ref) ? explode(':', $ref, 2) : [];

        return count($parts) === 2 ? [$parts[0], $parts[1]] : ['', ''];
    }

    private static function actor(): Actor
    {
        return Actor::fromUser(user()->getCurrentUser());
    }

    /** @return callable(string): bool */
    private static function gate(PageContext $ctx): callable
    {
        return static fn(string $permission): bool => $ctx->can($permission);
    }
}
