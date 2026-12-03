<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Navigation;

use Flute\Admin\Packages\Navigation\Surfaces\NavigationFormSurface;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;

class NavigationPackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');

        $this->loadTranslations('Resources/lang');

        $this->registerScss('Resources/assets/sass/navigation.scss');

        app(AdminSurfaceRegistry::class)->register(new NavigationFormSurface());
    }

    public function getPermissions(): array
    {
        return ['admin', 'admin.navigation'];
    }

    public function getPriority(): int
    {
        return 15;
    }
}
