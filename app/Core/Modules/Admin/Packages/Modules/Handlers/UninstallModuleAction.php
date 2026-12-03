<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Handlers;

use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;

final class UninstallModuleAction extends AbstractDeployAction
{
    protected function successKey(): string
    {
        return 'admin-modules.messages.uninstalled';
    }

    protected function errorKey(): string
    {
        return 'admin-modules.messages.uninstall_error';
    }

    protected function verb(ModuleActions $actions, ModuleInformation $module, ModuleManager $manager): void
    {
        $actions->uninstallModule($module, $manager);
    }

    protected function auditAction(): string
    {
        return 'admin.module.uninstalled';
    }
}
