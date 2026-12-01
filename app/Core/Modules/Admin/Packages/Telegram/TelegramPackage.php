<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Telegram;

use Flute\Admin\Packages\Search\Services\AdminActionsRegistry;
use Flute\Admin\Packages\Telegram\Surfaces\TelegramDisconnectSurface;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;

final class TelegramPackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');
        $this->loadViews('Resources/views', 'admin-telegram');
        $this->loadTranslations('Resources/lang');

        app(AdminSurfaceRegistry::class)->register(new TelegramDisconnectSurface());

        AdminActionsRegistry::register(
            'telegram-connect',
            __('admin-telegram.search.title'),
            'fontawesome.brands.telegram',
            '',
            __('admin-telegram.search.keywords'),
            '/admin/telegram',
            'admin.boss',
        );
    }

    public function getPermissions(): array
    {
        return ['admin', 'admin.boss'];
    }

    public function getPriority(): int
    {
        return 41;
    }
}
