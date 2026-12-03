<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Cosmetics;

use Flute\Admin\Support\AbstractAdminPackage;

class CosmeticsPackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');

        $this->loadTranslations('Resources/lang');
    }

    public function getPermissions(): array
    {
        return ['admin', 'admin.boss'];
    }

    public function getPriority(): int
    {
        return 15;
    }
}
