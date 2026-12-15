<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Tables;

use Flute\Admin\UI\Table\Column;

/**
 * Column set for the grouped servers list; rich cells are Blade views, this only maps row keys to cells.
 */
final class ServerColumns
{
    /**
     * @return list<Column>
     */
    public static function columns(): array
    {
        return [
            Column::make('identity', 'admin-server.fields.name.label')->sortable()->view('admin-server::cells.server'),

            Column::make('players', 'admin-server.tabs.players')->width('120px'),

            Column::make('peak24h', 'admin-server.stats.peak_24h')->width('112px'),

            Column::make('health', 'admin-server.tabs.integrations')
                ->width('200px')
                ->view('admin-server::cells.integrations'),
        ];
    }
}
