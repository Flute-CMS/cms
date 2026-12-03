<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Actions;

use Flute\Core\Database\Entities\Module;
use Flute\Core\ModulesManager\Contracts\ModuleActionInterface;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Runtime\WorkerRuntime;
use RuntimeException;

class ModuleDisable implements ModuleActionInterface
{
    use Concerns\FlushesTranslationCache;
    use Concerns\GuardsModuleLifecycle;

    /** @param bool $evenIfRequired the boot shutdown of a module whose own requirements fail; its dependents follow */
    public function __construct(
        private readonly bool $evenIfRequired = false,
    ) {
    }

    public function action(ModuleInformation &$module, ?ModuleManager $moduleManager = null): bool
    {
        $this->guardModuleKey($module->key);

        return $this->withLifecycleLock('module-disable:' . $module->key, fn() => $this->runDisable(
            $module,
            $moduleManager,
        ));
    }

    protected function runDisable(ModuleInformation &$module, ?ModuleManager $moduleManager = null): bool
    {
        $mm = $moduleManager ?? app(ModuleManager::class);

        $moduleGet = $mm->getModule($module->key);
        $statuses = $this->currentStatuses();
        $moduleGet->status = $statuses[$moduleGet->key] ?? ModuleManager::NOTINSTALLED;

        if ($moduleGet->status === ModuleManager::NOTINSTALLED) {
            throw new RuntimeException('Module is not installed in the system');
        }

        if ($moduleGet->status === ModuleManager::DISABLED) {
            throw new RuntimeException('Module already disabled');
        }

        if (!$this->evenIfRequired) {
            $this->guardNoActiveDependents($moduleGet, $statuses);
        }

        $this->disable($moduleGet);
        $this->e($moduleGet);

        return true;
    }

    protected function disable(ModuleInformation $moduleInformation): void
    {
        $module = Module::findOne(['key' => $moduleInformation->key]);

        $module->status = ModuleManager::DISABLED;

        $module->save();
        // The manager is reused by a bulk run: a dependent switched off here no longer holds back its dependency.
        $moduleInformation->status = ModuleManager::DISABLED;

        logs('modules')->info("Module {$module->key} was disabled in the Flute!");

        $this->flushCompiledTranslations();
        WorkerRuntime::restartAll();
    }

    protected function e(ModuleInformation $moduleInformation): void
    {
        $event = new \Flute\Core\ModulesManager\Events\ModuleDisable($moduleInformation->key, $moduleInformation);

        events()->dispatch($event, \Flute\Core\ModulesManager\Events\ModuleDisable::NAME);
    }
}
