<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Pages;

use Flute\Admin\Packages\Logs\Handlers\BulkClearLogsAction;
use Flute\Admin\Packages\Logs\Handlers\ClearLogAction;
use Flute\Admin\Packages\Logs\Queries\LogFileListQuery;
use Flute\Admin\Packages\Logs\Services\LogViewerService;
use Flute\Admin\Packages\Logs\Support\JournalHub;
use Flute\Admin\Packages\Logs\Surfaces\LogFileSurface;
use Flute\Admin\Packages\Logs\Tables\LogColumns;
use Flute\Admin\Packages\Logs\Tables\LogFilters;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\BulkAction;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;

/**
 * Logs list: the legacy Event Log screen on the new Admin UI runtime, over parsed log files.
 */
final class LogListPage extends Page
{
    public function title(): ?string
    {
        return 'admin-logs.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.system';
    }

    public function schema(PageContext $ctx): Schema
    {
        $state = TableState::fromQuery($ctx->all(), 'logs-table', ['name', 'entries', 'modified'], ['level']);

        $query = new LogFileListQuery(app(LogViewerService::class));
        $data = $query->paginate($state);
        $summary = $query->summary($state);

        $table = Table::make('logs-table')
            ->columns(LogColumns::columns())
            ->filters(LogFilters::filters())
            ->searchable(['name'])
            ->selectable()
            ->state($state)
            ->rows($data['rows'])
            ->total($data['total'])
            ->emptyText('admin-logs.labels.no_logs')
            ->expandable(LogFileSurface::ID)
            ->rowActions([
                RowAction::make('clearLog', 'admin-logs.clear_log')
                    ->icon('sl.linear.eraser')
                    ->color('danger')
                    ->confirmText(__('admin-logs.clear_confirm')),
                RowAction::askAi('logfile'),
            ])
            ->bulkActions([
                BulkAction::make('bulkClearLogs', 'admin-logs.clear_log')
                    ->icon('sl.linear.eraser')
                    ->color('danger')
                    ->confirmText(__('admin-logs.clear_confirm')),
            ]);

        $components = [
            Component::make('page-header', 'logs-header')->props([
                'title' => 'admin-logs.title',
                'description' => 'admin-logs.description',
                'icon' => 'sl.linear.folder-with-files',
            ]),
        ];

        $hub = JournalHub::errorTabs($ctx);
        if ($hub !== null) {
            $components[] = $hub;
        }

        $components[] = Component::make('stats-strip', 'logs-stats')->props([
            'items' => [
                ['label' => 'admin-logs.stats.files', 'value' => (string) $summary['files']],
                ['label' => 'admin-logs.stats.entries', 'value' => (string) $summary['entries']],
                [
                    'label' => 'admin-logs.stats.errors',
                    'value' => (string) $summary['errors'],
                    'tone' => $summary['errors'] > 0 ? 'danger' : 'success',
                ],
            ],
        ]);

        $components[] = $table;

        return Schema::make($components);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        // The "record" is a log file (no ORM entity), so authorization is the
        // page-level permission; the service sanitizes the file name itself.
        $registry->register(
            ActionDescriptor::make('clearLog')->authorize('admin.system')->handler(ClearLogAction::class),
        );

        $registry->register(
            ActionDescriptor::make('bulkClearLogs')->authorize('admin.system')->handler(BulkClearLogsAction::class),
        );

        return $registry;
    }
}
