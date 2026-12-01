<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs;

use Flute\Admin\Packages\Logs\Surfaces\JournalEntrySurface;
use Flute\Admin\Packages\Logs\Surfaces\LogFileSurface;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;

class LogsPackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');

        $this->loadTranslations('Resources/lang');

        $this->registerScss('Resources/assets/scss/logs.scss');

        app(AdminSurfaceRegistry::class)->register(new JournalEntrySurface());
        app(AdminSurfaceRegistry::class)->register(new LogFileSurface());
    }

    public function getPermissions(): array
    {
        return ['admin.boss', 'admin.journal'];
    }

    public function getPriority(): int
    {
        return 999;
    }
}
