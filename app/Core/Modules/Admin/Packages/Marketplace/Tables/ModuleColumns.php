<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace\Tables;

use Flute\Admin\UI\Table\Column;

/**
 * Storefront columns: identity first. Rich cells are Blade views (admin::ui.cells.*), so no markup lives in PHP.
 */
final class ModuleColumns
{
    /**
     * @return list<Column>
     */
    public static function columns(): array
    {
        return [
            Column::make('name', 'admin-marketplace.table.module')->sortable()->view('admin::ui.cells.module-identity'),

            Column::make('category', 'admin-marketplace.table.category')->badge(),

            Column::make('version', 'admin-marketplace.labels.version')->align('center')->sortable(),

            Column::make('price', 'admin-marketplace.labels.price')
                ->align('center')
                ->view('admin::ui.cells.module-price'),

            Column::make('downloads', 'admin-marketplace.labels.downloads')->align('right')->sortable(),

            Column::make('status', 'admin-marketplace.labels.status')
                ->align('center')
                ->view('admin::ui.cells.module-status'),
        ];
    }
}
