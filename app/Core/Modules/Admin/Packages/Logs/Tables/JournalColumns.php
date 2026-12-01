<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Tables;

use Flute\Admin\UI\Table\Column;

/**
 * Audit-log shape: what happened, who, on what and when. Everything else lives in the row surface.
 */
final class JournalColumns
{
    /**
     * @return list<Column>
     */
    public static function columns(): array
    {
        return [
            Column::make('eventLabel', 'admin-journal.columns.event')->view('admin::ui.cells.journal-event'),
            Column::make('actorName', 'admin-journal.columns.actor')->view('admin::ui.cells.journal-actor'),
            Column::make('objectLabel', 'admin-journal.columns.object')->view('admin::ui.cells.journal-object'),
            Column::make('occurredAt', 'admin-journal.columns.time')
                ->align('right')
                ->view('admin::ui.cells.journal-when'),
        ];
    }
}
