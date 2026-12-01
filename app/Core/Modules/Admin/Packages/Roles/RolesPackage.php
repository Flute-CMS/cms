<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles;

use Flute\Admin\Packages\Roles\Listeners\RoleSearchListener;
use Flute\Admin\Packages\Roles\Surfaces\RoleCreateSurface;
use Flute\Admin\Packages\Roles\Surfaces\RolePermissionPaneSurface;
use Flute\Admin\Packages\Search\Events\AdminSearchEvent;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;
use Throwable;

class RolesPackage extends AbstractAdminPackage
{
    /**
     * {@inheritdoc}
     */
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');

        $this->loadTranslations('Resources/lang');

        // Admin's own lang root is not auto-discovered: load it into the root namespace for permission descriptions.
        try {
            translation()->loadTranslationsFromDirectory(path('app/Core/Modules/Admin/Resources/lang'));
        } catch (Throwable $e) {
            logs()->warning($e);
        }

        $this->loadViews('Resources/views', 'admin-roles');

        events()->addListener(AdminSearchEvent::NAME, [RoleSearchListener::class, 'handle']);

        $this->registerScss('Resources/assets/sass/roles.scss');
        $this->registerScss('Resources/assets/sass/roles-editor.scss');

        app(AdminSurfaceRegistry::class)->register(new RolePermissionPaneSurface());
        app(AdminSurfaceRegistry::class)->register(new RoleCreateSurface());
    }

    /**
     * {@inheritdoc}
     */
    public function getPermissions(): array
    {
        return ['admin', 'admin.roles'];
    }

    public function getPriority(): int
    {
        return 11;
    }
}
