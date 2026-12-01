<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Redirects\Tables;

use Flute\Admin\UI\Table\Column;

/**
 * No markup in PHP: each rich cell declares a Blade view that owns the HTML.
 */
final class RedirectColumns
{
    /**
     * @return list<Column>
     */
    public static function columns(): array
    {
        return [
            Column::make('fromUrl', 'admin-redirects.table.rule')->sortable()->view('admin-redirects::cells.rule'),

            Column::make('conditions', 'admin-redirects.table.conditions')->view('admin-redirects::cells.conditions'),

            Column::make('issues', 'admin-redirects.table.status')
                ->align('right')
                ->width('160px')
                ->view('admin-redirects::cells.status'),
        ];
    }
}
