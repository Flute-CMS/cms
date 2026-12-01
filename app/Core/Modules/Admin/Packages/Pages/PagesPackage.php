<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages;

use Flute\Admin\Packages\Pages\Listeners\PageSearchListener;
use Flute\Admin\Packages\Pages\Surfaces\PageFormSurface;
use Flute\Admin\Packages\Search\Services\SlashCommandsRegistry;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;

class PagesPackage extends AbstractAdminPackage
{
    /**
     * {@inheritdoc}
     */
    public function initialize(): void
    {
        parent::initialize();

        $this->loadViews('Resources/views', 'admin-pages');

        $this->loadRoutesFromFile('routes.php');

        $this->loadTranslations('Resources/lang');

        SlashCommandsRegistry::register('page', __('admin-pages.search_pages'), 'sl.linear.file-text');

        events()->addSubscriber(new PageSearchListener());

        app(AdminSurfaceRegistry::class)->register(new PageFormSurface());
    }

    /**
     * {@inheritdoc}
     */
    public function getPermissions(): array
    {
        return ['admin', 'admin.pages'];
    }

    public function getPriority(): int
    {
        return 12;
    }
}
