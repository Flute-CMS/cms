<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Tables;

use Flute\Admin\UI\Table\Column;

/**
 * Column set for the pages list; rich cells declare a Blade view, so this class holds no markup.
 */
final class PageColumns
{
    /**
     * @return list<Column>
     */
    public static function columns(): array
    {
        return [
            Column::make('title', 'admin-pages.fields.title.label')->sortable()->view('admin::ui.cells.page-identity'),

            Column::make('status', 'admin-pages.fields.status')->view('admin-pages::cells.page-status'),

            Column::make('updatedAt', 'admin-pages.fields.updated_at')->sortable()->width('170px'),
        ];
    }
}
