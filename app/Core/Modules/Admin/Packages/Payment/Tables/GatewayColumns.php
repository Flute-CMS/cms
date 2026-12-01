<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Tables;

use Flute\Admin\UI\Table\Column;

/**
 * Column set for the payment-gateways table; rich cells declare a Blade view, so this class holds no markup.
 */
final class GatewayColumns
{
    /**
     * @return list<Column>
     */
    public static function columns(): array
    {
        return [
            Column::make('identity', 'admin-payment.table.name')
                ->sortable()
                ->view('admin::ui.cells.payment-gateway-identity'),

            Column::make('enabled', 'admin-payment.table.status')
                ->align('center')
                ->view('admin::ui.cells.gateway-status'),

            Column::make('createdAt', 'admin-payment.table.created_at')
                ->sortable()
                ->align('right')
                ->view('admin::ui.cells.muted-date'),
        ];
    }
}
