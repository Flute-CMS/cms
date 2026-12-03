<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey;

use Flute\Admin\Packages\ApiKey\Surfaces\ApiKeyCreateSurface;
use Flute\Admin\Packages\ApiKey\Surfaces\ApiKeyEditSurface;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;

class ApiKeyPackage extends AbstractAdminPackage
{
    /**
     * {@inheritdoc}
     */
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');

        $this->loadViews('Resources/views', 'admin-api');

        $this->loadTranslations('Resources/lang');

        $this->registerScss('Resources/assets/sass/api-keys.scss');
        $this->registerScss('Resources/assets/sass/api-tools.scss');

        $registry = app(AdminSurfaceRegistry::class);
        $registry->register(new ApiKeyCreateSurface());
        $registry->register(new ApiKeyEditSurface());
    }

    /**
     * {@inheritdoc}
     */
    public function getPermissions(): array
    {
        return ['admin', 'admin.boss'];
    }

    public function getPriority(): int
    {
        return 12;
    }
}
