<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Tables;

use Flute\Admin\UI\Table\Column;

/**
 * Columns for the logs file list. Rich cells are Blade views (admin::ui.cells.*), so no markup lives in PHP.
 */
final class LogColumns
{
    /**
     * @return list<Column>
     */
    public static function columns(): array
    {
        return [
            Column::make('name', 'admin-logs.labels.log_file')->sortable()->view('admin::ui.cells.log-file'),

            Column::make('levelCounts', 'admin-logs.labels.level')->view('admin::ui.cells.log-level-breakdown'),

            Column::make('entries', 'admin-logs.stats.entries')->align('center')->sortable()->badge(),

            Column::make('modified', 'admin-logs.labels.modified')->sortable()->align('right'),
        ];
    }
}
