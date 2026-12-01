<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Tables;

use Flute\Admin\UI\Table\Column;

/**
 * Column set for the invoices table; the buyer is projected as name/login/avatar so the identity cell needs no entity access.
 */
final class InvoiceColumns
{
    /**
     * @return list<Column>
     */
    public static function columns(): array
    {
        return [
            Column::make('buyer', 'admin-payment.table.user')->sortable()->view('admin-payment::player-cell'),

            Column::make('gateway', 'admin-payment.table.payment_system')->sortable()->badge(),

            Column::make('transactionId', 'admin-payment.table.transaction_id')->copyable(),

            Column::make('amount', 'admin-payment.table.amount')->sortable()->align('right'),

            Column::make('isPaid', 'admin-payment.table.status')
                ->sortable()
                ->align('center')
                ->view('admin::ui.cells.payment-status'),

            Column::make('createdAt', 'admin-payment.table.created')
                ->sortable()
                ->align('right')
                ->view('admin::ui.cells.muted-date'),
        ];
    }
}
