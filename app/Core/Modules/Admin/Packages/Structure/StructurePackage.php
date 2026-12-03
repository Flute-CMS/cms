<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Structure;

use Flute\Admin\Support\AbstractAdminPackage;

/**
 * Composes the Navigation and Footer packages into one screen; they must initialize first (lower priority number).
 */
class StructurePackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');

        $this->loadTranslations('Resources/lang');
    }

    public function getPermissions(): array
    {
        return ['admin', 'admin.navigation', 'admin.footer'];
    }

    public function getPriority(): int
    {
        return 16;
    }
}
