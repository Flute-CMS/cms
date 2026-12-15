<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Pages;

use Flute\Admin\Packages\Logs\Queries\AuditLogListQuery;
use Flute\Admin\Packages\Logs\Queries\JournalListQuery;
use Flute\Admin\Packages\Logs\Support\JournalHub;
use Flute\Admin\Packages\Logs\Surfaces\JournalEntrySurface;
use Flute\Admin\Packages\Logs\Tables\AuditLogColumns;
use Flute\Admin\Packages\Logs\Tables\JournalFilters;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\RemoteSelect;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;

/**
 * Security audit: the Journal's audit records, with the raw action code and IP a day-to-day view hides.
 */
final class AuditLogListPage extends Page
{
    public function title(): ?string
    {
        return 'admin-audit.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.boss';
    }

    public function schema(PageContext $ctx): Schema
    {
        $state = TableState::fromQuery(
            $ctx->all(),
            'audit-table',
            ['createdAt', 'action', 'entity'],
            ['entity', 'period', 'actor', 'event'],
        );

        $query = new AuditLogListQuery();
        $data = $query->paginate($state);
        $summary = $query->summary();

        $table = Table::make('audit-table')
            ->columns(AuditLogColumns::columns())
            ->filters(JournalFilters::filters(
                RemoteSelect::isAvailable('users') ? [] : app(JournalListQuery::class)->actorOptions(),
                false,
            ))
            ->searchable(['action', 'entity', 'entityId', 'ip'])
            ->expandable(JournalEntrySurface::ID)
            ->state($state)
            ->rows($data['rows'])
            ->total($data['total'])
            ->emptyText('admin-audit.empty');

        $components = [
            Component::make('page-header', 'audit-header')->props([
                'title' => 'admin-audit.title',
                'description' => 'admin-audit.description',
                'icon' => 'sl.linear.shield-check',
                'docs' => 'maintenance/journal',
            ]),
        ];

        $hub = JournalHub::tabs($ctx);
        if ($hub !== null) {
            $components[] = $hub;
        }

        $components[] = Component::make('stats-strip', 'audit-stats')->props([
            'items' => [
                ['label' => 'admin-audit.stats.total', 'value' => number_format($summary['total'], 0, '', ' ')],
                ['label' => 'admin-audit.stats.today', 'value' => number_format($summary['today'], 0, '', ' ')],
            ],
        ]);

        $components[] = $table;

        return Schema::make($components);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        return new ActionRegistry();
    }
}
