<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Tables;

use Flute\Admin\UI\Table\Filter;

/**
 * Toolbar filter for the gateways table: enabled/disabled status. Keys must match the query's filter mapping.
 */
final class GatewayFilters
{
    /**
     * @return list<Filter>
     */
    public static function filters(): array
    {
        return [
            Filter::statuses('status', __('admin-payment.table.status')),
        ];
    }
}
