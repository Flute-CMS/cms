<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Tables;

use Flute\Admin\UI\Table\Filter;

/**
 * Toolbar filters; keys must match the table filter allow-list and BackupListQuery's mapping.
 */
final class BackupFilters
{
    public const TYPES = ['module', 'theme', 'modules', 'themes', 'cms', 'full', 'vendor', 'composer'];

    /**
     * @return list<Filter>
     */
    public static function filters(): array
    {
        return [
            Filter::choices(
                'type',
                __('admin-backup.table.type'),
                array_combine(self::TYPES, array_map(
                    static fn(string $type): string => (string) __('admin-backup.types.' . $type),
                    self::TYPES,
                )),
            ),
            Filter::choices('storage', __('admin-backup.filters.storage'), [
                'zip' => (string) __('admin-backup.filters.storage_zip'),
                'dir' => (string) __('admin-backup.filters.storage_dir'),
            ]),
        ];
    }
}
