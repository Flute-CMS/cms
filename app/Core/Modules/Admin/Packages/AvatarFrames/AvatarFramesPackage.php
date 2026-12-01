<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames;

use Flute\Admin\Packages\AvatarFrames\Surfaces\AvatarFrameCreateSurface;
use Flute\Admin\Packages\AvatarFrames\Surfaces\AvatarFrameEditSurface;
use Flute\Admin\Packages\AvatarFrames\Surfaces\CosmeticGrantSurface;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;
use Flute\Core\Enums\CosmeticKind;

/** Cosmetic catalogues: avatar frames, profile frames, profile effects, nickname styles. */
class AvatarFramesPackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');

        $this->loadTranslations('Resources/lang');
        $this->loadViews('Resources/views', 'admin-avatar-frames');
        $this->registerScss('Resources/assets/sass/nick-styles.scss');

        $registry = app(AdminSurfaceRegistry::class);
        foreach (CosmeticKind::cases() as $kind) {
            $registry->register(new AvatarFrameCreateSurface($kind));
            $registry->register(new AvatarFrameEditSurface($kind));
            $registry->register(new CosmeticGrantSurface($kind));
        }
    }

    public function getPermissions(): array
    {
        return ['admin', 'admin.boss'];
    }

    public function getPriority(): int
    {
        return 14;
    }
}
