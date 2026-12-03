<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations;

use Flute\Admin\Packages\ApiIntegrations\Surfaces\OAuthClientCreateSurface;
use Flute\Admin\Packages\ApiIntegrations\Surfaces\OAuthClientEditSurface;
use Flute\Admin\Packages\ApiIntegrations\Surfaces\WebhookCreateSurface;
use Flute\Admin\Packages\ApiIntegrations\Surfaces\WebhookEditSurface;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;

class ApiIntegrationsPackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');

        $this->loadViews('Resources/views', 'admin-api-integrations');
        $this->loadTranslations('Resources/lang');

        $registry = app(AdminSurfaceRegistry::class);
        $registry->register(new OAuthClientCreateSurface());
        $registry->register(new OAuthClientEditSurface());
        $registry->register(new WebhookCreateSurface());
        $registry->register(new WebhookEditSurface());
    }

    public function getPermissions(): array
    {
        return ['admin', 'admin.boss'];
    }

    public function getPriority(): int
    {
        return 13;
    }
}
