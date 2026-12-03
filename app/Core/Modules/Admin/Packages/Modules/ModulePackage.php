<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules;

use Flute\Admin\Packages\Modules\Listeners\ModuleSearchListener;
use Flute\Admin\Packages\Modules\Surfaces\ModuleUploadSurface;
use Flute\Admin\Packages\Search\Events\AdminSearchEvent;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;

class ModulePackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');

        $this->loadViews('Resources/views', 'admin-modules');

        $this->loadTranslations('Resources/lang');

        events()->addListener(AdminSearchEvent::NAME, [ModuleSearchListener::class, 'handle']);

        $this->registerScss('Resources/assets/sass/module.scss');

        $registry = app(AdminSurfaceRegistry::class);
        $registry->register(new ModuleUploadSurface());
    }

    public function getPermissions(): array
    {
        return ['admin', 'admin.modules'];
    }

    public function getPriority(): int
    {
        return 13;
    }
}
