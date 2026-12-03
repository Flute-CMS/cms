<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager;

use Flute\Core\ModulesManager\Actions\ModuleActivate;
use Flute\Core\ModulesManager\Actions\ModuleDisable;
use Flute\Core\ModulesManager\Actions\ModuleInstall;
use Flute\Core\ModulesManager\Actions\ModuleUninstall;
use Flute\Core\ModulesManager\Actions\ModuleUpdate;
use Flute\Core\ModulesManager\Contracts\ModuleActionInterface;

class ModuleActions
{
    public function installModule(ModuleInformation $module, ?ModuleManager $moduleManager = null): bool
    {
        return $this->action(ModuleInstall::class, $module, $moduleManager);
    }

    public function uninstallModule(ModuleInformation $module, ?ModuleManager $moduleManager = null): bool
    {
        return $this->action(ModuleUninstall::class, $module, $moduleManager);
    }

    public function disableModule(ModuleInformation $module, ?ModuleManager $moduleManager = null): bool
    {
        return $this->action(ModuleDisable::class, $module, $moduleManager);
    }

    public function activateModule(ModuleInformation $module, ?ModuleManager $moduleManager = null): bool
    {
        return $this->action(ModuleActivate::class, $module, $moduleManager);
    }

    public function updateModule(ModuleInformation $module, ?ModuleManager $moduleManager = null): bool
    {
        return $this->action(ModuleUpdate::class, $module, $moduleManager);
    }

    /**
     * @param class-string<ModuleActionInterface> $className
     */
    protected function action(string $className, ModuleInformation &$module, ?ModuleManager $moduleManager = null): bool
    {
        $result = ( new $className() )->action($module, $moduleManager);
        // A module on or off changes the tabs, badges and decorations every profile shows.
        \Flute\Core\Support\UserData::changedAll();

        return $result;
    }
}
