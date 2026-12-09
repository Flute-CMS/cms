<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Pages;

use Flute\Admin\Packages\Backup\Handlers\BulkDeleteBackupsAction;
use Flute\Admin\Packages\Backup\Handlers\DeleteBackupAction;
use Flute\Admin\Packages\Backup\Handlers\DownloadBackupAction;
use Flute\Admin\Packages\Backup\Handlers\OpenCreateBackupAction;
use Flute\Admin\Packages\Backup\Handlers\RestoreBackupAction;
use Flute\Admin\Packages\Backup\Queries\BackupListQuery;
use Flute\Admin\Packages\Backup\Services\BackupService;
use Flute\Admin\Packages\Backup\Support\BackupLocator;
use Flute\Admin\Packages\Backup\Support\BackupTarget;
use Flute\Admin\Packages\Backup\Tables\BackupColumns;
use Flute\Admin\Packages\Backup\Tables\BackupFilters;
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
 * Backups list in the Admin UI runtime: two stat cards over one reactive table; restore is destructive, so it confirms and is gated per record.
 */
final class BackupListPage extends Page
{
    public function title(): ?string
    {
        return 'admin-backup.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.boss';
    }

    public function schema(PageContext $ctx): Schema
    {
        $service = app(BackupService::class);

        $state = TableState::fromQuery(
            $ctx->all(),
            'backups-table',
            ['date_formatted', 'size_formatted', 'name'],
            ['type', 'storage'],
        );

        $allBackups = $service->getBackups();
        $data = ( new BackupListQuery($service) )->paginate($state, $allBackups);
        $grandTotal = count($allBackups);
        $typeCounts = array_count_values(array_map(
            static fn(array $backup): string => (string) ( $backup['type'] ?? '' ),
            $allBackups,
        ));
        $typeCounts = array_intersect_key($typeCounts, array_flip(BackupFilters::TYPES));

        $table = Table::make('backups-table')
            ->columns(BackupColumns::columns())
            ->filters(BackupFilters::filters())
            ->searchable(['filename', 'name', 'type'])
            ->selectable()
            ->state($state)
            ->rows($data['rows'])
            ->total($data['total'])
            ->emptyText(__('admin-backup.table.empty'))
            ->prop('emptyHint', 'admin-backup.table.empty_hint')
            ->prop('emptyIcon', 'sl.linear.cloud-download')
            ->prop('emptyAction', ['label' => 'admin-backup.actions.create', 'action' => 'openCreateBackup'])
            ->rowActions([
                RowAction::make('restoreBackup', __('admin-backup.actions.restore'))
                    ->icon('sl.linear.restart')
                    ->color('warning')
                    ->confirmUsing(static fn(array $row): string => self::named('restore_named', $row)),
                RowAction::make('downloadBackup', __('admin-backup.actions.download'))
                    ->icon('sl.linear.download')
                    ->color('primary')
                    // Only full and core copies carry the database password and site keys; the rest download at once.
                    ->confirmUsing(static fn(array $row): string => in_array($row['type'] ?? '', ['full', 'cms'], true)
                        ? __('admin-backup.confirmations.download')
                        : ''),
                RowAction::make('deleteBackup', __('admin-backup.actions.delete'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmUsing(static fn(array $row): string => self::named('delete_named', $row)),
            ])
            ->bulkActions([
                BulkAction::make('bulkDeleteBackups', __('admin.bulk.delete_selected'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin.confirms.delete_selected')),
            ]);

        return Schema::make([
            Component::make('page-header', 'backups-header')
                ->props([
                    'title' => 'admin-backup.title',
                    'description' => $grandTotal > 0
                        ? __('admin-backup.summary', [
                            ':total' => $grandTotal,
                            ':size' => $service->getTotalBackupSize($allBackups),
                        ])
                        : 'admin-backup.description',
                    'icon' => 'sl.linear.cloud-download',
                    'docs' => 'maintenance/backups',
                ])
                ->children([
                    Component::make('button', 'backups-create')->props([
                        'label' => 'admin-backup.actions.create',
                        'icon' => 'sl.linear.add-circle',
                        'variant' => 'primary',
                        'action' => 'openCreateBackup',
                    ]),
                ]),
            ...(
                count($typeCounts) > 1
                    ? [Component::make('list-tabs', 'backups-tabs')->props([
                        'table' => 'backups-table',
                        'filter' => 'type',
                        'tabs' => [
                            ['value' => '', 'label' => 'admin.filters.status.all', 'count' => $grandTotal],
                            ...array_map(
                                static fn(string $type, int $count): array => [
                                    'value' => $type,
                                    'label' => 'admin-backup.types.' . $type,
                                    'count' => $count,
                                ],
                                array_keys($typeCounts),
                                $typeCounts,
                            ),
                        ],
                    ])] : []
            ),
            $table,
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('openCreateBackup')->authorize('admin.boss')->handler(OpenCreateBackupAction::class),
        );

        $registry->register(
            ActionDescriptor::make('restoreBackup')
                ->authorize('admin.boss')
                ->authorizeRecord($this->recordResolver('restore'), 'backup.restore', 'admin.boss')
                ->requiresElevation()
                ->handler(RestoreBackupAction::class),
        );

        $registry->register(
            ActionDescriptor::make('downloadBackup')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->authorizeRecord($this->recordResolver('download'), 'backup.download', 'admin.boss')
                ->handler(DownloadBackupAction::class),
        );

        $registry->register(
            ActionDescriptor::make('deleteBackup')
                ->authorize('admin.boss')
                ->authorizeRecord($this->recordResolver('delete'), 'backup.delete', 'admin.boss')
                ->requiresElevation()
                ->handler(DeleteBackupAction::class),
        );

        // Bulk authorizes each selected filename individually inside the handler.
        $registry->register(
            ActionDescriptor::make('bulkDeleteBackups')
                ->authorize('admin.boss')
                ->requiresElevation()
                ->handler(BulkDeleteBackupsAction::class),
        );

        return $registry;
    }

    /**
     * Per-record resolver for the IDOR gate: backups have no ORM id, so the gate
     * runs against a {@see BackupTarget} VO keyed by the trusted filename. Returns
     * null when the id is missing so the executor falls back to the string gate.
     *
     * @return callable(PageContext): ?object
     */
    private function recordResolver(string $operation): callable
    {
        return static function (PageContext $c) use ($operation): ?object {
            $filename = BackupLocator::filename($c);

            return $filename === '' ? null : new BackupTarget($operation, $filename);
        };
    }

    /** @param array<string, mixed> $row */
    private static function named(string $key, array $row): string
    {
        return __('admin-backup.confirmations.' . $key, [
            'name' => (string) ( $row['_name'] ?? '' ),
            'date' => (string) ( $row['date_formatted'] ?? '' ),
        ]);
    }
}
