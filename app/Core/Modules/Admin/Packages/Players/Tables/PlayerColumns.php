<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Tables;

use Flute\Admin\UI\Table\Column;
use Flute\Core\Players\Values\CellValue;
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

            Column::make('account', 'admin-players.directory.roles_balance')->view('admin::ui.cells.player-account'),
        ];

        $shown = 0;
        foreach ($moduleColumns as $module) {
            // A column blank on the whole page waits behind "Columns" instead of taking a default slot.
            $filled = array_filter($module['values'], static fn(mixed $v): bool => $v instanceof CellValue) !== [];
            $extra = !$filled || $shown >= self::MODULE_COLUMNS;
            $shown += $extra ? 0 : 1;
            $columns[] = Column::make($module['def']->key, $module['def']->label)
                ->align($module['def']->align)
                ->extra($extra)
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
