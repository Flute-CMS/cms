<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Theme;

use Flute\Admin\Support\AbstractAdminPackage;

class ThemePackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');

        $this->loadTranslations('Resources/lang');

        $this->loadViews('Resources/views', 'admin-theme');

        $this->registerScss('Resources/assets/scss/themes.scss');
    }

    public function getPermissions(): array
    {
        return ['admin', 'admin.themes'];
    }

    public function getPriority(): int
    {
        return 14;
    }
}
