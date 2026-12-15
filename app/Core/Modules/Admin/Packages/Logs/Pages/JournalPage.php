<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Pages;

use Flute\Admin\Packages\Logs\Queries\JournalListQuery;
use Flute\Admin\Packages\Logs\Support\JournalHub;
use Flute\Admin\Packages\Logs\Surfaces\JournalEntrySurface;
use Flute\Admin\Packages\Logs\Tables\JournalColumns;
use Flute\Admin\Packages\Logs\Tables\JournalFilters;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\RemoteSelect;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Journal\JournalFeed;

/**
 * Admin Journal: who did what, aggregated from every module's #[JournalSource]. Juniors see only their own rows without admin.journal.view_all.
 */
final class JournalPage extends Page
{
    public function title(): ?string
    {
        return 'admin-journal.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.journal';
    }

    public function schema(PageContext $ctx): Schema
    {
        $feed = app(JournalFeed::class);

        $state = TableState::fromQuery(
            $ctx->all(),
            'journal-table',
            ['occurredAt'],
            ['source', 'entity', 'entity_id', 'event', 'period', 'actor'],
        );

        $query = app(JournalListQuery::class);
        $data = $query->paginate($state);
        $source = (string) ( $state->filters()['source'] ?? '' ) ?: $feed->defaultSource();

        // Flat list only without the registry picker; a viewer scoped to own rows gets no other admins' names.
        $actorOptions = RemoteSelect::isAvailable('users') || !$ctx->can('admin.journal.view_all')
            ? []
            : $query->actorOptions();

        $table = Table::make('journal-table')
            ->columns(JournalColumns::columns())
            ->filters(JournalFilters::filters($actorOptions, audit: $source === 'audit'))
            ->searchable(['actorName', 'action', 'target', 'ip'])
            ->expandable(JournalEntrySurface::ID)
            ->state($state)
            ->rows($data['rows'])
            ->total($data['total'])
            ->emptyText('admin-journal.empty');

        $components = [
            Component::make('page-header', 'journal-header')->props([
                'title' => 'admin-journal.title',
                'description' => 'admin-journal.description',
                'icon' => 'sl.linear.clipboard-list',
                'docs' => 'maintenance/journal',
            ]),
        ];

        $hub = JournalHub::tabs($ctx);
        if ($hub !== null) {
            $components[] = $hub;
        }

        $tabs = $this->sourceTabs($feed);
        if ($tabs !== null) {
            $components[] = $tabs;
        }

        $components[] = $table;

        return Schema::make($components);
    }

    /**
     * Sources as tabs. The first source's tab carries an empty value (no URL filter); a lone source gets no tabs.
     */
    private function sourceTabs(JournalFeed $feed): ?Component
    {
        $sources = $feed->sources();
        if (count($sources) < 2) {
            return null;
        }

        $tabs = [];
        foreach ($sources as $index => $source) {
            $tabs[] = [
                'value' => $index === 0 ? '' : $source['source'],
                'label' => $source['label'],
            ];
        }

        return Component::make('list-tabs', 'journal-tabs')->props([
            'table' => 'journal-table',
            'filter' => 'source',
            'tabs' => $tabs,
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        return new ActionRegistry();
    }
}
