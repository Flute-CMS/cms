<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Currency\Tables;

use Flute\Admin\UI\Table\Filter;

/**
 * Toolbar filters (rate method); keys must match the table filter allow-list and CurrencyListQuery's mapping.
 */
final class CurrencyFilters
{
    /**
     * @return list<Filter>
     */
    public static function filters(): array
    {
        return [
            Filter::choices('rate_mode', __('admin-currency.fields.rate_mode.label'), [
                'auto' => (string) __('admin-currency.fields.rate_mode.auto'),
                'manual' => (string) __('admin-currency.fields.rate_mode.manual'),
            ]),
        ];
    }
}
