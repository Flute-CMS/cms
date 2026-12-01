<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates;

use Flute\Admin\Support\AbstractAdminPackage;

class NotificationTemplatesPackage extends AbstractAdminPackage
{
    /**
     * {@inheritdoc}
     */
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');

        $this->loadViews('Resources/views', 'admin-emails');

        $this->loadTranslations('Resources/lang');

        $this->registerScss('Resources/assets/scss/emails.scss');
    }

    /**
     * {@inheritdoc}
     */
    public function getPermissions(): array
    {
        return ['admin', 'admin.notifications'];
    }

    /**
     * {@inheritdoc}
     */
    public function getPriority(): int
    {
        return 18;
    }
}
