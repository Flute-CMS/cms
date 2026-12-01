<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Handlers;

use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;

final class BulkDisableModulesAction extends AbstractBulkDeployAction
{
    protected function ability(): string
    {
        return 'modules.disable';
    }

    protected function verb(ModuleActions $actions, ModuleInformation $module, ModuleManager $manager): void
    {
        $actions->disableModule($module, $manager);
    }

    protected function auditAction(): string
    {
        return 'admin.module.disabled';
    }

    protected function dependentsFirst(): bool
    {
        return true;
    }
}
