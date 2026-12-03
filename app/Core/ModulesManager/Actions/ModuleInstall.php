<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Actions;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Module;
use Flute\Core\ModulesManager\Contracts\ModuleActionInterface;
use Flute\Core\ModulesManager\Exceptions\ModuleNeedsAdaptationException;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\ModulesManager\ModuleMenu;
use Flute\Core\ModulesManager\ModuleMigrator;
use Flute\Core\Runtime\WorkerRuntime;
use Flute\Core\Support\AbstractModuleInstaller;
use RuntimeException;
use Throwable;

class ModuleInstall implements ModuleActionInterface
{
    use Concerns\ChecksModuleDependencies;
    use Concerns\FlushesTranslationCache;
    use Concerns\GuardsModuleLifecycle;

    protected ModuleManager $moduleManager;

    public function action(ModuleInformation &$module, ?ModuleManager $moduleManager = null): bool
    {
        $this->guardModuleKey($module->key);

        return $this->withLifecycleLock('module-install:' . $module->key, fn() => $this->runInstall(
            $module,
            $moduleManager,
        ));
    }

    protected function runInstall(ModuleInformation &$module, ?ModuleManager $moduleManager = null): bool
    {
        $this->moduleManager = $moduleManager ?? app(ModuleManager::class);

        $moduleGet = $this->moduleManager->getModule($module->key);

        if ($moduleGet->needsAdaptation()) {
            throw ModuleNeedsAdaptationException::of($moduleGet->key);
        }

        $moduleGet->assertRuntime();

        if ($moduleGet->status !== ModuleManager::NOTINSTALLED || $this->installedMeanwhile($module->key)) {
            throw new RuntimeException('Module already installed');
        }

        $this->checkModuleDependencies($moduleGet);

        // Composer, schema, installer, status: composer runs first, so a failure there needs no undo.
        // Migrations, shipped or generated, are recorded in the module's directory so uninstall can roll them back.
        $this->moduleManager->runComposerInstall($module);

        $migrator = new ModuleMigrator();

        try {
            $applied = $migrator->apply($module->key);
        } catch (Throwable $e) {
            // apply() gives no partial result; the module is not installed, so every
            // executed migration in its own directory came from this attempt.
            $migrator->rollback($module->key);

            throw $e;
        }

        // Status stays NOTINSTALLED until the very end; on any failure the schema this
        // call created is rolled back so a retry starts clean.
        try {
            if (!$this->runInstaller($module)) {
                $migrator->rollbackApplied($module->key, $applied);

                return false;
            }

            $this->initDb($module);
        } catch (Throwable $e) {
            $this->undoInstaller($module);

            try {
                $migrator->rollbackApplied($module->key, $applied);
            } catch (Throwable $rollbackError) {
                logs('modules')->error("Rollback after failed install of {$module->key} failed", [
                    'exception' => $rollbackError,
                ]);
            }

            throw $e;
        }

        $this->finished($module);
        $this->e($module);

        $this->flushCompiledTranslations();

        app(DatabaseConnection::class)->forceRefreshSchemaDeferred([$module->key]);
        WorkerRuntime::restartAllAfterRequest();

        return true;
    }

    protected function installerOf(ModuleInformation $module): ?object
    {
        $class = sprintf('\Flute\\Modules\\%s\\Installer', $module->key);

        return class_exists($class) ? new $class($module->key) : null;
    }

    /**
     * Undoes what the installer wrote outside the module's tables (site settings, menu items), while the tables exist.
     */
    protected function undoInstaller(ModuleInformation $module): void
    {
        try {
            $installer = $this->installerOf($module);
            if ($installer !== null && method_exists($installer, 'uninstall')) {
                $installer->uninstall($module);
            }
            // Only what this attempt recorded: an item the site owner made at the same address stays.
            if (ModuleMenu::owned($module->key)) {
                ModuleMenu::remove($module);
            }
        } catch (Throwable $e) {
            logs('modules')->error("Cleanup after failed install of {$module->key} failed", ['exception' => $e]);
        }
    }

    /** The module is installed and recorded: the installer's `installed()` runs; it can no longer undo the install. */
    protected function finished(ModuleInformation $module): void
    {
        try {
            $installer = $this->installerOf($module);
            if ($installer !== null && method_exists($installer, 'installed')) {
                $installer->installed($module);
            }
        } catch (Throwable $e) {
            logs('modules')->error("installed() of module {$module->key} failed", ['exception' => $e]);
        }
    }

    protected function runInstaller(ModuleInformation $module): bool
    {
        /** @var AbstractModuleInstaller|null $installer */
        $installer = $this->installerOf($module);

        if ($installer === null) {
            ModuleMenu::install($module);

            return true;
        }

        if (!method_exists($installer, 'install')) {
            throw new RuntimeException('install method into ' . $installer::class . " wasn't found");
        }

        if (!$installer->install($module)) {
            return false;
        }

        ModuleMenu::install($module);

        // Legacy installers build their own nav item; it goes last and is recorded as the module's.
        $item = $installer->getNavItem();
        if ($item !== null && $module->menu === [] && !ModuleMenu::owned($module->key)) {
            ModuleMenu::own($module->key, $item);
        }

        return true;
    }

    /** The manager read its statuses before the lifecycle lock; another process may have installed it since. */
    protected function installedMeanwhile(string $key): bool
    {
        $status = db()->select('status')->from('modules')->where('key', $key)->fetchAll()[0]['status'] ?? null;

        return is_string($status) && $status !== ModuleManager::NOTINSTALLED;
    }

    protected function initDb(ModuleInformation $moduleInformation): void
    {
        $module = Module::findOne(['key' => $moduleInformation->key]);

        $module->status = ModuleManager::DISABLED;
        $module->installedVersion = $moduleInformation->version;

        $module->save();

        logs('modules')->info("Module {$module->key} was installed in the Flute!");
    }

    protected function e(ModuleInformation $moduleInformation): void
    {
        $event = new \Flute\Core\ModulesManager\Events\ModuleInstall($moduleInformation->key, $moduleInformation);

        events()->dispatch($event, \Flute\Core\ModulesManager\Events\ModuleInstall::NAME);
    }
}
