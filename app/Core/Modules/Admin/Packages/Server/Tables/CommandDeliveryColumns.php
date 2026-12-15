<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Tables;

use Flute\Admin\UI\Table\Column;

/**
 * Delivery queue columns; the status pill is a Blade cell, the rest are plain values.
 */
final class CommandDeliveryColumns
{
    /**
     * @param bool $withServer the queue of every server needs to say whose row it is
     * @return list<Column>
     */
    public static function columns(bool $withServer = false): array
    {
        return [
            // Fixed widths: beside the side column the table is narrow, or dates and names break mid-word.
            Column::make('status', 'admin-server.connect.columns.status')
                ->width('128px')
                ->view('admin::ui.cells.command-delivery-status'),

            ...( $withServer ? [Column::make('server', 'admin-server.deliveries.columns.server')] : [] ),

            // Beside the side column the player sits under the action, not in a column of its own.
            Column::make(
                'what',
                'admin-server.connect.columns.command',
            )->view('admin::ui.cells.command-delivery-what', [
                'withPlayer' => !$withServer,
            ]),
            ...(
                $withServer
                    ? [
                        Column::make('player', 'admin-server.connect.columns.player')
                            ->width('112px')
                            ->view('admin::ui.cells.command-delivery-player'),
                    ] : []
            ),
            Column::make('last_error', 'admin-server.connect.columns.last_error')->view(
                'admin::ui.cells.command-delivery-reason',
            ),

            Column::make('createdAt', 'admin-server.connect.columns.created_at')
                ->view('admin::ui.cells.muted-date')
                ->sortable()
                ->align('right'),
        ];
    }
}
