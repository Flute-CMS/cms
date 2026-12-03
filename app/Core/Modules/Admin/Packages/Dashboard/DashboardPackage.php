<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Dashboard;

use Flute\Admin\Support\AbstractAdminPackage;

class DashboardPackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');

        $this->loadViews('Resources/views', 'admin-dashboard');

        $this->loadTranslations('Resources/lang');

        $this->registerScss('Resources/assets/scss/dashboard.scss');
    }

    public function getPermissions(): array
    {
        return ['admin'];
    }

    public function getPriority(): int
    {
        return 1;
    }
}
