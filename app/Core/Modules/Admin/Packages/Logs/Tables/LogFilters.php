<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Tables;

use Flute\Admin\UI\Table\Filter;

/**
 * Keeps only files with entries of the chosen level; the key must match the allow-list in LogFileListQuery.
 */
final class LogFilters
{
    /**
     * @return list<Filter>
     */
    public static function filters(): array
    {
        $levels = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];

        $options = [];
        foreach ($levels as $level) {
            $options[$level] = __('admin-logs.level_labels.' . $level);
        }

        return [
            Filter::choices('level', __('admin-logs.labels.level'), $options, 'admin-logs.all_levels'),
        ];
    }
}
