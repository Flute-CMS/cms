<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Footer;

use Flute\Admin\Packages\Footer\Surfaces\FooterItemFormSurface;
use Flute\Admin\Packages\Footer\Surfaces\FooterSocialFormSurface;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;

class FooterPackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');

        $this->loadTranslations('Resources/lang');

        $registry = app(AdminSurfaceRegistry::class);
        $registry->register(new FooterItemFormSurface());
        $registry->register(new FooterSocialFormSurface());
    }

    public function getPermissions(): array
    {
        return ['admin', 'admin.footer'];
    }

    public function getPriority(): int
    {
        return 16;
    }
}
