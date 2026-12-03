<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup;

use Flute\Admin\Packages\Backup\Surfaces\CreateBackupSurface;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;

class BackupPackage extends AbstractAdminPackage
{
    /**
     * {@inheritdoc}
     */
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');

        $this->loadTranslations('Resources/lang');

        app(AdminSurfaceRegistry::class)->register(new CreateBackupSurface());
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
