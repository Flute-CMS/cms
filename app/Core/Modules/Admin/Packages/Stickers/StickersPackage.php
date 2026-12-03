<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Stickers;

use Flute\Admin\Packages\Search\Services\AdminActionsRegistry;
use Flute\Admin\Packages\Stickers\Pages\StickerPacksPage;
use Flute\Admin\Packages\Stickers\Surfaces\StickerPackSurface;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;
use Flute\Core\Discussion\Stickers\StickerCatalog;

final class StickersPackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');
        $this->loadViews('Resources/views', 'admin-stickers');
        $this->loadTranslations('Resources/lang');
        $this->registerScss('Resources/assets/sass/stickers.scss');

        app(AdminSurfaceRegistry::class)->register(new StickerPackSurface());

        AdminActionsRegistry::register(
            'stickers',
            __('admin-stickers.search.title'),
            'sl.linear.smile-circle',
            '',
            __('admin-stickers.search.keywords'),
            StickerPacksPage::URL,
            StickerCatalog::PERMISSION,
        );
    }

    public function getPermissions(): array
    {
        return ['admin', StickerCatalog::PERMISSION];
    }

    public function getPriority(): int
    {
        return 42;
    }
}
