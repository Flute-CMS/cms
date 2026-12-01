<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace\Tables;

use Flute\Admin\UI\Table\Filter;

/**
 * Toolbar controls for the storefront: ordering only, since the left rail already carries status, price and category.
 */
final class ModuleFilters
{
    /**
     * @return list<Filter>
     */
    public static function filters(): array
    {
        return [
            Filter::make('sort', __('admin-marketplace.labels.sort_by'))
                ->emptyLabel('admin-marketplace.labels.sort_popular')
                ->options([
                    'name' => __('admin-marketplace.labels.sort_name'),
                    'free' => __('admin-marketplace.labels.sort_free'),
                    'installed' => __('admin-marketplace.labels.sort_installed'),
                ]),
        ];
    }
}
