<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Handlers;

use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleDependencyInstaller;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;

/**
 * Flips an installed module active or disabled. The UI sends no direction; the current status decides.
 */
final class ToggleModuleAction extends AbstractDeployAction
{
    private bool $activating = false;

    protected function verb(ModuleActions $actions, ModuleInformation $module, ModuleManager $manager): void
    {
        $this->activating = $module->status !== ModuleManager::ACTIVE;

        if ($this->activating) {
            ( new ModuleDependencyInstaller($manager, $actions) )->ensure($module);
            $actions->activateModule($module, $manager);

            return;
        }

        $actions->disableModule($module, $manager);
    }

    protected function leavesModuleActive(): bool
    {
        return $this->activating;
    }

    protected function successKey(): string
    {
        return $this->activating ? 'admin-modules.messages.activated' : 'admin-modules.messages.disabled';
    }

    protected function errorKey(): string
    {
        return $this->activating ? 'admin-modules.messages.activation_error' : 'admin-modules.messages.disable_error';
    }

    protected function auditAction(): string
    {
        return $this->activating ? 'admin.module.activated' : 'admin.module.disabled';
    }
}
