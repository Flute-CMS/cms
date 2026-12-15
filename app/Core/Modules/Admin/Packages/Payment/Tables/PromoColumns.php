<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Tables;

use Flute\Admin\UI\Table\Column;

/**
 * Column set for the promo-codes table; rich cells declare a Blade view, so this class holds no markup.
 */
final class PromoColumns
{
    /**
     * @return list<Column>
     */
    public static function columns(): array
    {
        return [
            Column::make('code', 'admin-payment.table.code')->sortable()->copyable()->badge(),

            Column::make('value', 'admin-payment.table.value')->align('right'),

            Column::make('usagesLeft', 'admin-payment.table.usages_left')->align('center'),

            Column::make('uses30d', 'admin-payment.table.uses_30d')->align('center'),

            Column::make('status', 'admin-payment.table.status')->align('center')->view('admin::ui.cells.promo-status'),

            Column::make('expiresAt', 'admin-payment.table.expires_at')
                ->sortable()
                ->align('right')
                ->view('admin::ui.cells.muted-date', ['emptyLabel' => 'admin-payment.status.no_expiry']),
        ];
    }
}
