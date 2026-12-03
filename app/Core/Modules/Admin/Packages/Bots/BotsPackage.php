<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Bots;

use Flute\Admin\Packages\Bots\Surfaces\BotCommandEditSurface;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;

final class BotsPackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');
        $this->loadViews('Resources/views', 'admin-bots');
        $this->loadTranslations('Resources/lang');

        app(AdminSurfaceRegistry::class)->register(new BotCommandEditSurface());
    }

    public function getPermissions(): array
    {
        return ['admin', 'admin.socials'];
    }

    public function getPriority(): int
    {
        return 43;
    }
}
