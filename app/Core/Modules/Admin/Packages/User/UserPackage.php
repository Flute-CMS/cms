<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User;

use Flute\Admin\Packages\User\Surfaces\UserEditSurface;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;

class UserPackage extends AbstractAdminPackage
{
    /**
     * {@inheritdoc}
     */
    public function initialize(): void
    {
        parent::initialize();

        $this->loadViews('Resources/views', 'admin-users');

        $this->loadRoutesFromFile('routes.php');

        $this->loadTranslations('Resources/lang');

        $this->registerScss('Resources/assets/sass/user.scss');

        $surfaces = app(AdminSurfaceRegistry::class);
        $surfaces->register(new UserEditSurface());
    }

    /**
     * {@inheritdoc}
     */
    public function getPermissions(): array
    {
        return ['admin', 'admin.users'];
    }

    public function getPriority(): int
    {
        return 10;
    }
}
