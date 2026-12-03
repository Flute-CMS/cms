<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Tables;

use Flute\Admin\UI\Table\Column;
use Flute\Core\Players\Values\ColumnDef;

/**
 * Column set of the Players list. Module columns (#[PlayerColumn]) slot in before the status column.
 *
 * @see \Flute\Core\Players\Contracts\PlayerListColumn
 */
final class PlayerColumns
{
    /** Module columns the default layout shows; the ones after them wait for the wide layout. */
    private const MODULE_COLUMNS = 2;

    /**
     * @param list<array{def: ColumnDef, values: array<int, mixed>}> $moduleColumns
     * @return list<Column>
     */
    public static function columns(array $moduleColumns = []): array
    {
        $columns = [
            Column::make('name', 'admin-players.directory.player')->view('admin::ui.cells.player-identity')->sortable(),

            Column::make('identities', 'admin-players.directory.linked')->view('admin::ui.cells.player-identities'),

            Column::make('account', 'admin-players.account')->view('admin::ui.cells.player-account'),
        ];

        foreach (array_values($moduleColumns) as $index => $module) {
            $columns[] = Column::make($module['def']->key, $module['def']->label)
                ->align($module['def']->align)
                ->extra($index >= self::MODULE_COLUMNS)
                ->view('admin::ui.cells.player-module-cell');
        }

        $columns[] = Column::make('status', 'admin-players.directory.status.label')->view(
            'admin::ui.cells.player-status',
        );

        $columns[] = Column::make('lastSeenAt', 'admin-players.last_seen')
            ->view('admin::ui.cells.player-activity')
            ->sortable()
            ->align('right');

        return $columns;
    }
}
