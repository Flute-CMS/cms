<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Handlers;

use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;

final class DisableModuleAction extends AbstractDeployAction
{
    protected function successKey(): string
    {
        return 'admin-modules.messages.disabled';
    }

    protected function errorKey(): string
    {
        return 'admin-modules.messages.disable_error';
    }

    protected function verb(ModuleActions $actions, ModuleInformation $module, ModuleManager $manager): void
    {
        $actions->disableModule($module, $manager);
    }

    protected function auditAction(): string
    {
        return 'admin.module.disabled';
    }
}
