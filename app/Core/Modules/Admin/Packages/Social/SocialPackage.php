<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Social;

use Flute\Admin\Packages\Social\Surfaces\SocialFormSurface;
use Flute\Admin\Packages\Social\Surfaces\SocialSetupSurface;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;

class SocialPackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');

        $this->loadViews('Resources/views', 'admin-social');

        $this->loadTranslations('Resources/lang');

        $this->registerScss('Resources/assets/scss/social.scss');

        app(AdminSurfaceRegistry::class)->register(new SocialFormSurface());
        app(AdminSurfaceRegistry::class)->register(new SocialSetupSurface());
    }

    public function getPermissions(): array
    {
        return ['admin', 'admin.socials'];
    }

    public function getPriority(): int
    {
        return 11;
    }
}
