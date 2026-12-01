<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Currency\Tables;

use Flute\Admin\UI\Table\Column;

/**
 * No markup in PHP: rich cells are Blade views that own the escaped HTML.
 */
final class CurrencyColumns
{
    /**
     * @return list<Column>
     */
    public static function columns(): array
    {
        return [
            Column::make('code', 'admin-currency.fields.code.label')->sortable()->view('admin::ui.cells.currency-code'),

            Column::make('minimum_value', 'admin-currency.fields.minimum_value.label')->sortable()->align('right'),

            Column::make('exchange_rate', __('admin-currency.fields.rate.column', [
                ':unit' => config('lk.currency_view'),
            ]))
                ->sortable()
                ->view('admin::ui.cells.currency-rate'),

            Column::make('gateways', 'admin-currency.fields.gateways.label')->view('admin::ui.cells.currency-gateways'),
        ];
    }
}
