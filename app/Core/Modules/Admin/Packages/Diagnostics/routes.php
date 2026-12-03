<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Diagnostics\Pages\EnvironmentPage;
use Flute\Admin\Packages\Diagnostics\Pages\ErrorsPage;
use Flute\Admin\Packages\Diagnostics\Pages\ModuleFilesPage;
use Flute\Admin\Packages\Diagnostics\Pages\SchedulerPage;
use Flute\Core\Router\Router;

/**
 * Router::page wires GET, GET ?_fragment reloads and POST ?_action triage (CSRF is enforced by the macro's middleware).
 */
Router::page('/admin/diagnostics/errors', ErrorsPage::class);
Router::page('/admin/diagnostics/scheduler', SchedulerPage::class)->name('admin.diagnostics.scheduler');
Router::page('/admin/diagnostics/module-files', ModuleFilesPage::class);
Router::page('/admin/diagnostics/environment', EnvironmentPage::class);
