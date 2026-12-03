<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Tables;

use Flute\Admin\UI\Table\Column;

/** Columns of the gateway notification journal, shared by the list and the invoice page. */
final class WebhookEventColumns
{
    private const T = 'admin-payment.events.table.';

    /**
     * @param bool $withGateway false on an invoice page: every row is that invoice's gateway
     * @return list<Column>
     */
    public static function columns(bool $withGateway = true): array
    {
        return [
            Column::make('receivedAt', self::T . 'received')->view('admin::ui.cells.muted-date'),
            ...( $withGateway ? [Column::make('gateway', self::T . 'gateway')] : [] ),
            Column::make('origin', self::T . 'origin'),
            Column::make('type', self::T . 'type'),
            ...( $withGateway ? [Column::make('transaction', self::T . 'invoice')->copyable()] : [] ),
            Column::make('amount', self::T . 'amount')->align('right'),
            Column::make('state', self::T . 'state')->view('admin-payment::event-state'),
            Column::make('reason', self::T . 'reason'),
        ];
    }
}
