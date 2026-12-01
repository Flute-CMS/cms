<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Modules\Controllers\ModulesController;
use Flute\Admin\Packages\Modules\Pages\ModuleListPage;
use Flute\Admin\Packages\Modules\Pages\ModuleViewPage;
use Flute\Core\Router\Router;

Router::page('/admin/modules', ModuleListPage::class);

// Archive upload target of the `modules.upload` surface. The controller
// re-checks admin.boss plus a per-record gate before installing.
router()
    ->post('/admin/modules/install', [ModulesController::class, 'installModule'])
    ->middleware(['can:admin.boss', 'csrf', 'elevated']);

// After the static POST above: `install` is not a module key.
Router::page('/admin/modules/{key}', ModuleViewPage::class)->where('key', '[A-Za-z0-9_\-]{1,64}');
