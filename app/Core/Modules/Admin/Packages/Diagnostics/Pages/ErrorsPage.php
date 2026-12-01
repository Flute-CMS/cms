<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Diagnostics\Pages;

use Flute\Admin\Packages\Diagnostics\Handlers\ReopenErrorAction;
use Flute\Admin\Packages\Diagnostics\Handlers\ResolveErrorAction;
use Flute\Admin\Packages\Diagnostics\Queries\CrashGroupsQuery;
use Flute\Admin\Packages\Diagnostics\Support\CrashLocator;
use Flute\Admin\Packages\Diagnostics\Support\CrashTriage;
use Flute\Admin\Packages\Diagnostics\Surfaces\ErrorDetailSurface;
use Flute\Admin\Packages\Diagnostics\Tables\CrashGroupColumns;
use Flute\Admin\Packages\Diagnostics\Tables\CrashGroupFilters;
use Flute\Admin\Packages\Logs\Support\JournalHub;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;

/**
 * Diagnostics errors screen: a triage queue of crash groups, opening on the unresolved ones.
 */
final class ErrorsPage extends Page
{
    public function title(): ?string
    {
        return 'admin-diagnostics.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.boss';
    }

    public function schema(PageContext $ctx): Schema
    {
        $query = new CrashGroupsQuery();
        $summary = $query->summary();

        // Raw log files are the debugging context for these groups: one tab away,
        // never a nav entry of their own.
        return Schema::make(array_values(array_filter([
            $this->header(),
            JournalHub::errorTabs($ctx),
            $this->stats($summary),
            $this->statusTabs(),
            $this->table($ctx, $query, $summary),
        ])));
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $resolver = static fn(PageContext $c): ?object => CrashLocator::group($c);

        $registry->register(
            ActionDescriptor::make('resolveError')
                ->authorize('admin.boss')
                ->authorizeRecord($resolver, 'crash.resolve', 'admin.boss')
                ->handler(ResolveErrorAction::class),
        );

        $registry->register(
            ActionDescriptor::make('reopenError')
                ->authorize('admin.boss')
                ->authorizeRecord($resolver, 'crash.resolve', 'admin.boss')
                ->handler(ReopenErrorAction::class),
        );

        return $registry;
    }

    private function header(): Component
    {
        return Component::make('page-header', 'diagnostics-header')->props([
            'title' => 'admin-diagnostics.title',
            'description' => 'admin-diagnostics.description',
            'icon' => 'sl.linear.bug',
        ]);
    }

    /**
     * Counts the list cannot state. A triage action refreshes this strip, so the counts never go on the tabs.
     * @param array{groups:int,unresolved:int,occurrences:int,last24h:int,lastSeen:string} $summary
     */
    private function stats(array $summary): Component
    {
        return Component::make('stats-strip', CrashTriage::STATS)->props([
            'items' => [
                [
                    'label' => 'admin-diagnostics.stats.unresolved',
                    'value' => (string) $summary['unresolved'],
                    'tone' => $summary['unresolved'] > 0 ? 'danger' : 'success',
                    'hint' => 'admin-diagnostics.stats.unresolved_hint',
                ],
                [
                    'label' => 'admin-diagnostics.stats.last24h',
                    'value' => (string) $summary['last24h'],
                    'tone' => $summary['last24h'] > 0 ? 'danger' : 'success',
                    'hint' => $summary['last24h'] > 0
                        ? 'admin-diagnostics.stats.last24h_hint'
                        : 'admin-diagnostics.stats.last24h_quiet',
                ],
                [
                    'label' => 'admin-diagnostics.stats.occurrences',
                    'value' => (string) $summary['occurrences'],
                    'hint' => 'admin-diagnostics.stats.occurrences_hint',
                ],
                [
                    'label' => 'admin-diagnostics.stats.last_seen',
                    'value' => $summary['lastSeen'],
                ],
            ],
        ]);
    }

    /**
     * Empty status is unresolved: the screen opens on what still needs a look, not on "All".
     */
    private function statusTabs(): Component
    {
        return Component::make('list-tabs', CrashTriage::TABS)->props([
            'table' => CrashTriage::TABLE,
            'filter' => 'status',
            'tabs' => [
                [
                    'value' => CrashGroupsQuery::STATUS_UNRESOLVED,
                    'label' => 'admin-diagnostics.filters.unresolved',
                ],
                [
                    'value' => CrashGroupsQuery::STATUS_ALL,
                    'label' => 'admin-diagnostics.filters.all',
                ],
                [
                    'value' => CrashGroupsQuery::STATUS_RESOLVED,
                    'label' => 'admin-diagnostics.filters.resolved',
                ],
            ],
        ]);
    }

    /**
     * @param array{groups:int,unresolved:int,occurrences:int,last24h:int,lastSeen:string} $summary
     */
    private function table(PageContext $ctx, CrashGroupsQuery $query, array $summary): Table
    {
        $state = TableState::fromQuery($ctx->all(), CrashTriage::TABLE, ['count', 'lastSeen'], ['status', 'order']);

        $data = $query->paginate($state);

        // An empty default tab is an all-clear, not an empty store: "no errors" would lie while a resolved pile sits one tab away.
        $allClear = $summary['groups'] > 0;

        return Table::make(CrashTriage::TABLE)
            ->columns(CrashGroupColumns::columns())
            ->filters(CrashGroupFilters::filters())
            ->searchable(['message', 'exception', 'location'])
            ->cardView('admin-diagnostics::error-card')
            ->expandable(ErrorDetailSurface::ID)
            ->state($state)
            ->rows($data['rows'])
            ->total($data['total'])
            ->rowActions($this->rowActions())
            ->emptyText($allClear ? 'admin-diagnostics.empty.all_clear' : 'admin-diagnostics.table.empty')
            ->prop(
                'emptyHint',
                $allClear ? 'admin-diagnostics.empty.all_clear_hint' : 'admin-diagnostics.empty.none_hint',
            )
            ->prop('emptyIcon', $allClear ? 'sl.linear.shield-check' : 'sl.linear.inbox');
    }

    /**
     * @return list<RowAction>
     */
    private function rowActions(): array
    {
        return [
            RowAction::make('resolveError', __('admin-diagnostics.actions.resolve'))
                ->icon('sl.linear.check-circle')
                ->color('primary')
                ->visibleWhen(static fn(array $row): bool => empty($row['resolved'])),

            RowAction::make('reopenError', __('admin-diagnostics.actions.reopen'))
                ->icon('sl.linear.undo-left')
                ->visibleWhen(static fn(array $row): bool => !empty($row['resolved'])),

            RowAction::askAi('error', 'message'),
        ];
    }
}
