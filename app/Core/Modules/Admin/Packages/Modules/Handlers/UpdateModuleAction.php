<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Handlers;

use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;

/**
 * Update an installed module to the on-disk version.
 *
 * Runs synchronously, as the legacy screen did: no queue infrastructure exists yet.
 */
final class UpdateModuleAction extends AbstractDeployAction
{
    protected function successKey(): string
    {
        return 'admin-modules.messages.updated';
    }

    protected function errorKey(): string
    {
        return 'admin-modules.messages.update_error';
    }

    protected function verb(ModuleActions $actions, ModuleInformation $module, ModuleManager $manager): void
    {
        $actions->updateModule($module, $manager);
    }

    protected function auditAction(): string
    {
        return 'admin.module.updated';
    }
}
