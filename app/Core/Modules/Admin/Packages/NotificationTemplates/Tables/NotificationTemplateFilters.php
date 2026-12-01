<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Tables;

use Flute\Admin\Packages\NotificationTemplates\Queries\NotificationTemplateListQuery;
use Flute\Admin\UI\Table\Filter;
use Flute\Core\Modules\Notifications\Services\NotificationTemplateService;

/**
 * Toolbar filter for the list: who sends it. Status is the list tabs. Keys must match the table's filter allow-list and the query mapping.
 */
final class NotificationTemplateFilters
{
    /**
     * @return list<Filter>
     */
    public static function filters(): array
    {
        $moduleOptions = [];
        foreach (app(NotificationTemplateService::class)->getModules() as $module) {
            $moduleOptions[(string) $module] = NotificationTemplateListQuery::sourceLabel((string) $module);
        }

        return [
            Filter::choices(
                'module',
                __('admin-notifications.fields.module'),
                $moduleOptions,
                'admin-notifications.filters.all',
            ),
        ];
    }
}
