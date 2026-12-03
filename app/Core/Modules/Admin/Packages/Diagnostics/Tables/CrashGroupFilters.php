<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Diagnostics\Tables;

use Flute\Admin\UI\Table\Filter;

/**
 * Ordering only: status is the tab strip above the list, so a select here would duplicate that state.
 */
final class CrashGroupFilters
{
    /**
     * @return list<Filter>
     */
    public static function filters(): array
    {
        return [
            Filter::choices(
                'order',
                __('admin-diagnostics.filters.order'),
                [
                    'frequent' => (string) __('admin-diagnostics.filters.order_frequent'),
                    'oldest' => (string) __('admin-diagnostics.filters.order_oldest'),
                ],
                'admin-diagnostics.filters.order_recent',
            ),
        ];
    }
}
