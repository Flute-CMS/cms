<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Tables;

use Flute\Admin\UI\Table\Filter;

/**
 * Toolbar filter for the promo-codes table: discount type (amount/percentage).
 */
final class PromoFilters
{
    /**
     * @return list<Filter>
     */
    public static function filters(): array
    {
        return [
            Filter::choices('type', __('admin-payment.table.type'), [
                'amount' => __('admin-payment.type.fixed'),
                'percentage' => __('admin-payment.type.percentage'),
            ]),
        ];
    }
}
