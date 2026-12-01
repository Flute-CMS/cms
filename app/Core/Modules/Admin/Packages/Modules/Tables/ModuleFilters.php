<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Tables;

use Flute\Admin\UI\Table\Filter;

/**
 * Toolbar filter for install and activation status; the key must match the allow-list in ModuleListQuery.
 */
final class ModuleFilters
{
    /**
     * @return list<Filter>
     */
    public static function filters(): array
    {
        return [
            Filter::choices('status', __('admin.filters.status_label'), [
                'active' => (string) __('admin-modules.status.active'),
                'disabled' => (string) __('admin-modules.status.disabled'),
                'not_installed' => (string) __('admin-modules.status.not_installed'),
                'updates' => (string) __('admin-modules.status.updates'),
            ]),
        ];
    }
}
