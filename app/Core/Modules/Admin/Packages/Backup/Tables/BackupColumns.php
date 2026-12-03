<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Tables;

use Flute\Admin\UI\Table\Column;

/**
 * Column set for the backups list. No markup in PHP: rich cells are Blade views that own the escaped HTML.
 */
final class BackupColumns
{
    /**
     * @return list<Column>
     */
    public static function columns(): array
    {
        return [
            Column::make('type', 'admin-backup.table.type')->view('admin::ui.cells.backup-type'),

            Column::make('name', 'admin-backup.table.name'),

            Column::make('filename', 'admin-backup.table.filename')->view('admin::ui.cells.code', ['copy' => true]),

            Column::make('size_formatted', 'admin-backup.table.size')->align('right')->sortable(),

            Column::make('date_formatted', 'admin-backup.table.date')
                ->align('right')
                ->sortable()
                ->view('admin::ui.cells.muted-date'),
        ];
    }
}
