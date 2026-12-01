<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Redirects;

use Flute\Admin\Packages\Redirects\Surfaces\RedirectFormSurface;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;

class RedirectsPackage extends AbstractAdminPackage
{
    /**
     * {@inheritdoc}
     */
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');

        $this->registerScss('Resources/assets/scss/conditions.scss');

        $this->loadViews('Resources/views', 'admin-redirects');

        $this->loadTranslations('Resources/lang');

        app(AdminSurfaceRegistry::class)->register(new RedirectFormSurface());
    }

    /**
     * {@inheritdoc}
     */
    public function getPermissions(): array
    {
        return ['admin', 'admin.system'];
    }

    public function getPriority(): int
    {
        return 16;
    }
}
