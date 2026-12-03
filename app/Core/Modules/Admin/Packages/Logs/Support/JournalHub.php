<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Support;

use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;

/**
 * Two tab hubs under the page title: Journal (who did what, plus the audit table) and Errors (crashes, raw log files
 * and the module files still to fetch).
 */
final class JournalHub
{
    private const TABS = [
        ['label' => 'admin-journal.hub.activity', 'href' => '/admin/journal', 'permission' => 'admin.journal'],
        ['label' => 'admin-journal.hub.audit', 'href' => '/admin/audit', 'permission' => 'admin.boss'],
    ];

    private const ERRORS = [
        ['label' => 'admin-journal.hub.errors', 'href' => '/admin/diagnostics/errors', 'permission' => 'admin.boss'],
        ['label' => 'admin-journal.hub.files', 'href' => '/admin/logs', 'permission' => 'admin.system'],
        [
            'label' => 'admin-journal.hub.module_files',
            'href' => '/admin/diagnostics/module-files',
            'permission' => 'admin.boss',
        ],
        [
            'label' => 'admin-journal.hub.environment',
            'href' => '/admin/diagnostics/environment',
            'permission' => 'admin.boss',
        ],
    ];

    public static function tabs(PageContext $ctx): ?Component
    {
        return self::strip($ctx, self::TABS, 'journal-hub-tabs');
    }

    public static function errorTabs(PageContext $ctx): ?Component
    {
        return self::strip($ctx, self::ERRORS, 'errors-hub-tabs');
    }

    /** @param list<array{label:string,href:string,permission:string}> $set */
    private static function strip(PageContext $ctx, array $set, string $id): ?Component
    {
        $tabs = [];

        foreach ($set as $tab) {
            if ($ctx->can($tab['permission'])) {
                $tabs[] = ['label' => $tab['label'], 'href' => $tab['href']];
            }
        }

        if (count($tabs) < 2) {
            return null;
        }

        return Component::make('page-tabs', $id)->props(['tabs' => $tabs]);
    }
}
