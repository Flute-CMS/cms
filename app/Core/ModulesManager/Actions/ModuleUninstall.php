<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Actions;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Module;
use Flute\Core\ModulesManager\Contracts\ModuleActionInterface;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\ModulesManager\ModuleMenu;
use Flute\Core\ModulesManager\ModuleMigrator;
use Flute\Core\Runtime\WorkerRuntime;
use RuntimeException;

class ModuleUninstall implements ModuleActionInterface
{
    use Concerns\FlushesTranslationCache;
    use Concerns\GuardsModuleLifecycle;

    protected ModuleManager $moduleManager;

    public function action(ModuleInformation &$module, ?ModuleManager $moduleManager = null): bool
    {
        $this->guardModuleKey($module->key);

        return $this->withLifecycleLock('module-uninstall:' . $module->key, fn() => $this->runUninstall(
            $module,
            $moduleManager,
        ));
    }

    protected function runUninstall(ModuleInformation &$module, ?ModuleManager $moduleManager = null): bool
    {
        $this->moduleManager = $moduleManager ?? app(ModuleManager::class);
        $moduleGet = $this->moduleManager->getModule($module->key);
        $statuses = $this->currentStatuses();
        $moduleGet->status = $statuses[$moduleGet->key] ?? ModuleManager::NOTINSTALLED;
        $this->guardNoActiveDependents($moduleGet, $statuses);

        $installerClassDir = sprintf('Flute\\Modules\\%s\\Installer', $module->key);

        $hasComposerJson = fs()->exists(path('app/Modules/' . $module->key . '/composer.json'));

        // A 1.x installer may not even load against the 2.0 core; skipping it keeps such a module removable.
        if (!$moduleGet->needsAdaptation() && class_exists($installerClassDir)) {
            $installer = new $installerClassDir($module->key);

            if (!method_exists($installer, 'uninstall')) {
                throw new RuntimeException("Uninstall method in the {$installerClassDir} wasn't found");
            }

            // The module's own cleanup runs FIRST, while its tables still exist —
            // it may read/export its data before the schema is dropped.
            $uninstall = $installer->uninstall($module);

            if (!$uninstall) {
                return false;
            }
        }

        // Listeners must run while the module files and DB row still exist.
        $this->e($moduleGet);

        // Drop the module's tables by rolling back its whole migration directory
        // (shipped + entity-generated). Must precede file removal, since the
        // rollback loads each migration class from disk.
        if ($moduleGet->status !== ModuleManager::NOTINSTALLED) {
            ( new ModuleMigrator() )->rollback($module->key);
        }

        ModuleMenu::remove($moduleGet);
        $this->forgetSettings($module->key);

        $this->uninstall($moduleGet);

        if ($hasComposerJson) {
            $this->moduleManager->runComposerInstall(null, true);
        }

        $this->moduleManager->clearCache();
        app(DatabaseConnection::class)->forceRefreshSchema([]);

        $this->flushCompiledTranslations();
        WorkerRuntime::restartAll();

        return true;
    }

    protected function uninstall(ModuleInformation $moduleInformation): void
    {
        $module = Module::findOne(['key' => $moduleInformation->key]);
        if (!$module instanceof Module) {
            throw new RuntimeException("Installed module record for {$moduleInformation->key} wasn't found");
        }

        $module->delete();
        $moduleInformation->status = ModuleManager::NOTINSTALLED;

        fs()->remove(BASE_PATH . 'app/Modules/' . $moduleInformation->key);

        logs('modules')->info("Module {$module->key} was deleted from the Flute!");
    }

    /**
     * Site-owner settings go with the module, or a reinstall brings them back. Only shipped config files are touched.
     */
    protected function forgetSettings(string $key): void
    {
        $forgotten = false;

        foreach (glob(path('app/Modules/' . $key . '/Resources/config/*.php')) ?: [] as $shipped) {
            $name = basename($shipped);

            foreach ([config()->getConfigsPath(), config()->writeDirectory()] as $directory) {
                $saved = $directory . DIRECTORY_SEPARATOR . $name;
                if ($directory !== null && is_file($saved)) {
                    unlink($saved);
                    $forgotten = true;
                }
            }
        }

        if ($forgotten) {
            config()->invalidateCompiledCache();
        }
    }

    protected function e(ModuleInformation $moduleInformation): void
    {
        $event = new \Flute\Core\ModulesManager\Events\ModuleDelete($moduleInformation->key, $moduleInformation);

        events()->dispatch($event, \Flute\Core\ModulesManager\Events\ModuleDelete::NAME);
    }
}
