<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Tables;

use Flute\Admin\UI\Table\Column;

/**
 * Journal row language plus the IP behind the action, the one fact this screen adds.
 */
final class AuditLogColumns
{
    /**
     * @return list<Column>
     */
    public static function columns(): array
    {
        return [
            Column::make('action', 'admin-audit.columns.event')->sortable()->view('admin::ui.cells.journal-event'),
            Column::make('actorName', 'admin-audit.columns.actor')->view('admin::ui.cells.journal-actor'),
            Column::make('entity', 'admin-audit.columns.object')->sortable()->view('admin::ui.cells.journal-object'),
            Column::make('ip', 'admin-audit.columns.ip')->align('right'),
            Column::make('createdAt', 'admin-audit.columns.created_at')
                ->sortable()
                ->align('right')
                ->view('admin::ui.cells.journal-when'),
        ];
    }
}
