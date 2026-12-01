<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Handlers;

use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleDependencyInstaller;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;

final class BulkActivateModulesAction extends AbstractBulkDeployAction
{
    protected function ability(): string
    {
        return 'modules.activate';
    }

    /** `$module` is the record as selected: a refresh builds new ones, so its status is the one before this action. */
    protected function verb(ModuleActions $actions, ModuleInformation $module, ModuleManager $manager): void
    {
        $manager->refreshModules(false);
        $current = $manager->getModule($module->key);

        // Switched on a moment ago, as what another selected module requires.
        if ($current->status === ModuleManager::ACTIVE && $module->status !== ModuleManager::ACTIVE) {
            return;
        }

        ( new ModuleDependencyInstaller($manager, $actions) )->ensure($current);
        $actions->activateModule($current, $manager);
    }

    protected function auditAction(): string
    {
        return 'admin.module.activated';
    }
}
