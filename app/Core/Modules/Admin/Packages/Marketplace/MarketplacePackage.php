<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace;

use Flute\Admin\Support\AbstractAdminPackage;

class MarketplacePackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadViews('Resources/views', 'admin-marketplace');

        $this->loadRoutesFromFile('routes.php');

        $this->loadTranslations('Resources/lang');

        $this->registerScss('Resources/assets/scss/marketplace.scss');
    }

    public function getPermissions(): array
    {
        return ['admin', 'admin.system'];
    }

    public function getPriority(): int
    {
        return 15;
    }
}
