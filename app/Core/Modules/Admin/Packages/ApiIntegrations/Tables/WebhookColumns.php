<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Tables;

use Flute\Admin\UI\Table\Column;

/**
 * Columns for the webhooks list; cells are Blade partials. The encrypted signing secret is never a column.
 */
final class WebhookColumns
{
    /**
     * @return list<Column>
     */
    public static function columns(): array
    {
        return [
            Column::make('url', 'admin-api-integrations.webhooks.fields.url.label')->view('admin::ui.cells.code', [
                'copy' => true,
            ]),

            Column::make('events', 'admin-api-integrations.webhooks.fields.events.label')->view(
                'admin::ui.cells.chips',
            ),

            Column::make('active', 'admin-api-integrations.webhooks.fields.active.label')
                ->align('center')
                ->view('admin::ui.cells.boolean-pill', [
                    'trueLabel' => 'admin-api-integrations.webhooks.status.active',
                    'falseLabel' => 'admin-api-integrations.webhooks.status.paused',
                ]),

            Column::make('failureCount', 'admin-api-integrations.webhooks.fields.failures.label')
                ->sortable()
                ->align('center')
                ->view('admin::ui.cells.count-pill', [
                    'icon' => 'sl.linear.danger-triangle',
                    'zeroLabel' => 'def.no',
                ]),

            Column::make('lastStatus', 'admin-api-integrations.webhooks.fields.last_status.label')->align('center'),

            Column::make('createdAt', 'admin-api-integrations.webhooks.fields.created_at.label')
                ->sortable()
                ->align('right'),
        ];
    }
}
