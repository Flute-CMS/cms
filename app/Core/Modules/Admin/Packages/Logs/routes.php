<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Logs\Pages\AuditLogListPage;
use Flute\Admin\Packages\Logs\Pages\JournalPage;
use Flute\Admin\Packages\Logs\Pages\LogListPage;
use Flute\Core\Router\Router;

Router::page('/admin/journal', JournalPage::class);

// Kept as deep links — the Journal (/admin/journal) is the single nav entry, but
// the raw log-file viewer and the audit table stay reachable by URL.
Router::page('/admin/logs', LogListPage::class);
Router::page('/admin/audit', AuditLogListPage::class);
