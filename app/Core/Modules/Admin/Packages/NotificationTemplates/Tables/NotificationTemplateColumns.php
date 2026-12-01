<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Tables;

use Flute\Admin\UI\Table\Column;

/**
 * Column set for the notification-templates list. Markup lives in Blade cell views, not here.
 */
final class NotificationTemplateColumns
{
    /**
     * @return list<Column>
     */
    public static function columns(): array
    {
        return [
            Column::make('identity', 'admin-notifications.fields.title')->view('admin::ui.cells.notification-identity'),

            Column::make('module', 'admin-notifications.fields.module')->sortable()->badge(),

            Column::make('channels', 'admin-notifications.fields.channels')->view(
                'admin::ui.cells.notification-channels',
            ),

            Column::make('status', 'admin-notifications.fields.status')
                ->align('center')
                ->view('admin::ui.cells.notification-status'),
        ];
    }
}
