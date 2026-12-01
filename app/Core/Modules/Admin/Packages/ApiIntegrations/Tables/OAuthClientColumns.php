<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Tables;

use Flute\Admin\UI\Table\Column;

/**
 * Columns for the OAuth clients list; cells are Blade partials that own the escaped HTML. The secret is never rendered.
 */
final class OAuthClientColumns
{
    /**
     * @return list<Column>
     */
    public static function columns(): array
    {
        return [
            Column::make('name', 'admin-api-integrations.oauth.fields.name.label')->sortable(),

            Column::make('clientId', 'admin-api-integrations.oauth.fields.client_id.label')->view(
                'admin::ui.cells.code',
            ),

            Column::make('type', 'admin-api-integrations.oauth.fields.type.label')->align('center'),

            Column::make('scopes', 'admin-api-integrations.oauth.fields.scopes.label')->view('admin::ui.cells.chips', [
                'max' => 3,
            ]),

            Column::make('createdAt', 'admin-api-integrations.oauth.fields.created_at.label')
                ->sortable()
                ->align('right'),
        ];
    }
}
