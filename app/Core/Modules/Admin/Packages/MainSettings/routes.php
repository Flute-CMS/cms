<?php

declare(strict_types = 1);

use Flute\Admin\Packages\MainSettings\Pages\ModuleSettingsPage;
use Flute\Admin\Packages\MainSettings\Pages\SettingsPage;
use Flute\Core\Router\Router;

Router::page('/admin/main-settings', SettingsPage::class)->name('admin.main-settings');
Router::page('/admin/modules/{key}/settings', ModuleSettingsPage::class)->where('key', '[A-Za-z0-9_\-]{1,64}');
