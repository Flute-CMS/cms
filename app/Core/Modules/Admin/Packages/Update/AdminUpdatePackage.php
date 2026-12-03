<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update;

use Flute\Admin\Packages\Update\Queries\UpdateListQuery;
use Flute\Admin\Support\AbstractAdminPackage;

class AdminUpdatePackage extends AbstractAdminPackage
{
    /**
     * {@inheritdoc}
     */
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');

        $this->loadViews('Resources/views', 'admin-update');

        $this->loadTranslations('Resources/lang');

        $this->registerScss('Resources/assets/sass/update.scss');
    }

    /**
     * {@inheritdoc}
     */
    public function getPermissions(): array
    {
        return ['admin', 'admin.update'];
    }

    /**
     * {@inheritdoc}
     */
    public function getPriority(): int
    {
        return 14;
    }

    /**
     * Pending update count for the shell nav badge; read on every admin render, so it never throws and asks no one:
     * what the platform offers is known from the last visit to the update center.
     */
    public static function availableUpdatesCount(): int
    {
        try {
            $updates = app(\Flute\Core\Update\Services\UpdateService::class)->getAvailableUpdates();
        } catch (\Throwable) {
            return 0;
        }

        $count = empty($updates['cms']) ? 0 : 1;

        return max($count, (int) cache()->get(UpdateListQuery::PENDING, 0));
    }
}
