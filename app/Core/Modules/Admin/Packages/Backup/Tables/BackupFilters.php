<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Tables;

use Flute\Admin\UI\Table\Filter;

/**
 * Toolbar filters; keys must match the table filter allow-list and BackupListQuery's mapping.
 */
final class BackupFilters
{
    /**
     * @return list<Filter>
     */
    public static function filters(): array
    {
        return [
            Filter::choices('type', __('admin-backup.table.type'), [
                'module' => __('admin-backup.types.module'),
                'theme' => __('admin-backup.types.theme'),
                'modules' => __('admin-backup.types.modules'),
                'themes' => __('admin-backup.types.themes'),
                'cms' => __('admin-backup.types.cms'),
                'full' => __('admin-backup.types.full'),
                'vendor' => __('admin-backup.types.vendor'),
                'composer' => __('admin-backup.types.composer'),
            ]),
            Filter::choices('storage', __('admin-backup.filters.storage'), [
                'zip' => (string) __('admin-backup.filters.storage_zip'),
                'dir' => (string) __('admin-backup.filters.storage_dir'),
            ]),
        ];
    }
}
