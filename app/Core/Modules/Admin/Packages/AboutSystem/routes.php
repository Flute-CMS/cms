<?php

declare(strict_types = 1);

use Flute\Admin\Packages\AboutSystem\Controllers\SystemReportController;
use Flute\Admin\Packages\AboutSystem\Pages\AboutSystemPage;
use Flute\Core\Router\Router;

Router::page('/admin/about-system', AboutSystemPage::class);

router()->get('/admin/about-system/download-report', [SystemReportController::class, 'download'])->middleware([
    'can:admin.boss',
    'csrf',
]);
