<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey\Tables;

use Flute\Admin\UI\Table\Column;

/**
 * No markup in PHP: rich cells are Blade views that own the escaped HTML; the key is shown masked.
 */
final class ApiKeyColumns
{
    /**
     * @return list<Column>
     */
    public static function columns(): array
    {
        return [
            Column::make('name', 'admin-apikey.fields.name.label')->sortable(),

            Column::make('key', 'admin-apikey.fields.key.label')->view('admin::ui.cells.api-key-masked'),

            Column::make('permissions', 'admin-apikey.fields.permissions.label')
                ->align('center')
                ->view('admin::ui.cells.count-pill', [
                    'icon' => 'sl.linear.shield-check',
                    'zeroLabel' => 'def.no',
                ]),

            Column::make('lastUsedAt', 'admin-apikey.fields.last_used_at')
                ->sortable()
                ->view('admin::ui.cells.muted-date', [
                    'emptyLabel' => 'admin-apikey.fields.never',
                ]),

            Column::make('createdAt', 'admin-apikey.fields.created_at')->sortable()->align('right'),

            Column::make('isActive', 'admin-apikey.fields.status')
                ->align('center')
                ->view('admin::ui.cells.toggle', [
                    'action' => 'toggleApiKey',
                    'onLabel' => 'admin-apikey.status.active',
                    'offLabel' => 'admin-apikey.status.disabled',
                    'confirmOff' => 'admin-apikey.confirms.disable_key',
                ]),
        ];
    }
}
