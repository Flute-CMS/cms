<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Announcements;

use Flute\Admin\Packages\Announcements\Support\AnnouncementTexts;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Core\Localization\TranslatableRegistry;

/** Admin side of site announcements; the public side is Core\Modules\Announcements. */
final class AnnouncementsPackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');
        $this->loadViews('Resources/views', 'admin-announcements');
        $this->loadTranslations('Resources/lang');
        $this->registerScss('Resources/assets/scss/announcements.scss');

        /** @var TranslatableRegistry $texts */
        $texts = app(TranslatableRegistry::class);
        $texts->register(new AnnouncementTexts());
    }

    public function getPermissions(): array
    {
        return ['admin', 'admin.announcements.view'];
    }

    public function getPriority(): int
    {
        return 17;
    }
}
