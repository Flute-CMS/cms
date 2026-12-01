<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Actions;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Module;
use Flute\Core\ModulesManager\Contracts\ModuleActionInterface;
use Flute\Core\ModulesManager\Exceptions\ModuleNeedsAdaptationException;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Runtime\WorkerRuntime;
use RuntimeException;

class ModuleActivate implements ModuleActionInterface
{
    use Concerns\ChecksModuleDependencies;
    use Concerns\FlushesTranslationCache;
    use Concerns\GuardsModuleLifecycle;

    protected ModuleManager $moduleManager;

    public function action(ModuleInformation &$module, ?ModuleManager $moduleManager = null): bool
    {
        $this->guardModuleKey($module->key);

        return $this->withLifecycleLock('module-activate:' . $module->key, fn() => $this->runActivate(
            $module,
            $moduleManager,
        ));
    }

    protected function runActivate(ModuleInformation &$module, ?ModuleManager $moduleManager = null): bool
    {
        $this->moduleManager = $moduleManager ?? app(ModuleManager::class);

        $moduleGet = $this->moduleManager->getModule($module->key);

        if ($moduleGet->needsAdaptation()) {
            throw ModuleNeedsAdaptationException::of($moduleGet->key);
        }

        if ($moduleGet->licenceWithheld) {
            throw new RuntimeException(__('admin-modules.licence.notice'));
        }

        $moduleGet->assertRuntime();

        if ($moduleGet->status === ModuleManager::NOTINSTALLED) {
            throw new RuntimeException('Module is not installed in the system');
        }

        if ($moduleGet->status === ModuleManager::ACTIVE) {
            throw new RuntimeException('Module already activated');
        }

        $this->checkModuleDependencies($moduleGet);

        $this->activate($moduleGet);
        $this->e($moduleGet);
        $this->flushCompiledTranslations();

        app(DatabaseConnection::class)->forceRefreshSchemaDeferred([$module->key]);
        WorkerRuntime::restartAllAfterRequest();

        return true;
    }

    protected function activate(ModuleInformation $moduleInformation): void
    {
        $module = Module::findOne(['key' => $moduleInformation->key]);

        $module->status = ModuleManager::ACTIVE;

        $module->save();

        logs('modules')->info("Module {$module->key} was activated in the Flute!");
    }

    protected function e(ModuleInformation $moduleInformation): void
    {
        $event = new \Flute\Core\ModulesManager\Events\ModuleActivate($moduleInformation->key, $moduleInformation);

        events()->dispatch($event, \Flute\Core\ModulesManager\Events\ModuleActivate::NAME);
    }
}
