<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Handlers;

use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleDependencyInstaller;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;

/**
 * Install a module already present on disk and turn it on, together with the modules it needs.
 */
final class InstallModuleAction extends AbstractDeployAction
{
    private bool $installed = false;

    protected function leavesModuleActive(): bool
    {
        return true;
    }

    protected function successKey(): string
    {
        return 'admin-modules.messages.installed';
    }

    protected function errorKey(): string
    {
        return $this->installed ? 'admin-modules.upload.errors.enable_failed' : 'admin-modules.messages.install_error';
    }

    protected function verb(ModuleActions $actions, ModuleInformation $module, ModuleManager $manager): void
    {
        ( new ModuleDependencyInstaller($manager, $actions) )->ensure($module);

        // A repeated press (a replay after sudo or a worker restart) finds it installed already: only turn it on.
        if ($manager->getModule($module->key)->status === ModuleManager::NOTINSTALLED) {
            $actions->installModule($module, $manager);
            $manager->refreshModules();
        }
        $this->installed = true;

        $current = $manager->getModule($module->key);
        if ($current->status !== ModuleManager::ACTIVE) {
            $actions->activateModule($current, $manager);
        }
    }

    protected function auditAction(): string
    {
        return 'admin.module.installed';
    }
}
