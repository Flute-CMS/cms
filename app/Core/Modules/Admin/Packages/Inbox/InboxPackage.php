<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Inbox;

use Flute\Admin\Support\AbstractAdminPackage;

class InboxPackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');
        $this->loadTranslations('Resources/lang');
    }

    /** Entering the panel is enough: what the screen shows is decided per source. */
    public function getPermissions(): array
    {
        return ['admin'];
    }

    public function getPriority(): int
    {
        return 998;
    }
}
