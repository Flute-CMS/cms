<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Tables;

use Flute\Admin\UI\Table\Column;

/**
 * Columns for the modules list, identity first. Rich cells are Blade views (admin::ui.cells.*), so no markup lives in PHP.
 */
final class ModuleColumns
{
    /**
     * @return list<Column>
     */
    public static function columns(): array
    {
        return [
            Column::make('name', 'admin-modules.table.name')->sortable()->view('admin::ui.cells.module-pkg-identity'),

            Column::make('version', 'admin-modules.table.version')
                ->sortable()
                ->view('admin::ui.cells.module-pkg-version'),

            Column::make('status', 'admin-modules.table.status')
                ->sortable()
                ->align('center')
                ->view('admin::ui.cells.module-pkg-status'),

            Column::make('settings', '')->align('right')->view('admin::ui.cells.module-pkg-settings'),
        ];
    }
}
