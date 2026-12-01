<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Diagnostics\Tables;

use Flute\Admin\UI\Table\Column;

/**
 * Columns for the crash-groups table; rich cells come from the shared Blade cell views, not inline markup.
 */
final class CrashGroupColumns
{
    /**
     * @return list<Column>
     */
    public static function columns(): array
    {
        return [
            Column::make('message', 'admin-diagnostics.table.error'),

            Column::make('exception', 'admin-diagnostics.table.type')->copyable(),

            Column::make('location', 'admin-diagnostics.table.location'),

            Column::make('source', 'admin-diagnostics.table.source')->align('center')->badge(),

            Column::make('count', 'admin-diagnostics.table.count')
                ->align('center')
                ->sortable()
                ->view('admin::ui.cells.count-pill'),

            Column::make('lastSeen', 'admin-diagnostics.table.last_seen')
                ->align('center')
                ->sortable()
                ->view('admin::ui.cells.muted-date'),
        ];
    }
}
