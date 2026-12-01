<?php

declare(strict_types = 1);

// PHPStan bootstrap: runtime constants that bootstrap/app.php and public/index.php define.
// Helper functions need nothing here — app/Helpers is inside the analysed paths.
defined('BASE_PATH') || define('BASE_PATH', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR);

foreach ([
    'FLUTE_START',
    'FLUTE_BOOTSTRAP_START',
    'FLUTE_ROUTER_START',
    'FLUTE_ROUTER_END',
    'FLUTE_EVENTS_END',
    'FLUTE_DISPATCH_END',
    'FLUTE_DEFERRED_SAVE_END',
    'FLUTE_DB_SETUP_END',
    'FLUTE_CONTAINER_START',
    'FLUTE_CONTAINER_END',
] as $flutePhpstanConst) {
    defined($flutePhpstanConst) || define($flutePhpstanConst, 0.0);
}

foreach (['FLUTE_DEBUG', 'FLUTE_WORKER', 'FLUTE_IONCUBE_AVAILABLE', 'FLUTE_HELPERS_OK'] as $flutePhpstanConst) {
    defined($flutePhpstanConst) || define($flutePhpstanConst, false);
}

// Compat class_alias() shims are invisible to static discovery; running them registers the aliases.
require_once dirname(__DIR__, 2) . '/app/Core/Modules/Admin/Platform/Fields/SelectOptionsBuilder.php';
require_once dirname(__DIR__, 2) . '/app/Core/Modules/Admin/Services/TableExportService.php';
require_once dirname(__DIR__, 2) . '/app/Core/Modules/Admin/Platform/Sight.php';
