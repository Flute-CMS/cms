<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Handlers;

use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleDependencyInstaller;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;

final class ActivateModuleAction extends AbstractDeployAction
{
    protected function leavesModuleActive(): bool
    {
        return true;
    }

    protected function successKey(): string
    {
        return 'admin-modules.messages.activated';
    }

    protected function errorKey(): string
    {
        return 'admin-modules.messages.activation_error';
    }

    protected function verb(ModuleActions $actions, ModuleInformation $module, ModuleManager $manager): void
    {
        ( new ModuleDependencyInstaller($manager, $actions) )->ensure($module);
        $actions->activateModule($module, $manager);
    }

    protected function auditAction(): string
    {
        return 'admin.module.activated';
    }
}
