<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Actions;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Module;
use Flute\Core\ModulesManager\Contracts\ModuleActionInterface;
use Flute\Core\ModulesManager\Exceptions\ModuleNeedsAdaptationException;
use Flute\Core\ModulesManager\Exceptions\ModuleUpdateNotUndoneException;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\ModulesManager\ModuleMenu;
use Flute\Core\ModulesManager\ModuleMigrator;
use Flute\Core\Runtime\WorkerRuntime;
use RuntimeException;
use Throwable;

class ModuleUpdate implements ModuleActionInterface
{
    use Concerns\ChecksModuleDependencies;
    use Concerns\FlushesTranslationCache;
    use Concerns\GuardsModuleLifecycle;

    protected ModuleManager $moduleManager;

    private bool $stepsStarted = false;

    public function action(ModuleInformation &$module, ?ModuleManager $moduleManager = null): bool
    {
        $this->guardModuleKey($module->key);

        return $this->withLifecycleLock('module-update:' . $module->key, fn() => $this->runUpdate(
            $module,
            $moduleManager,
        ));
    }

    protected function runUpdate(ModuleInformation &$module, ?ModuleManager $moduleManager = null): bool
    {
        $this->moduleManager = $moduleManager ?? app(ModuleManager::class);

        $moduleGet = $this->moduleManager->getModule($module->key);

        $updaterClassDir = sprintf('\Flute\\Modules\\%s\\Updater', $module->key);

        if ($moduleGet->status === ModuleManager::NOTINSTALLED) {
            throw new RuntimeException('Module is not installed');
        }

        if ($moduleGet->needsAdaptation()) {
            throw ModuleNeedsAdaptationException::of($moduleGet->key);
        }

        // Its updater would not load: the new version would be recorded with its data steps skipped for good.
        if ($moduleGet->licenceWithheld) {
            throw new RuntimeException(__('admin-modules.licence.notice'));
        }

        $this->checkModuleDependencies($moduleGet);

        $newVersion = $module->version;

        // Dependencies first: the update steps may need them, and a composer failure
        // must not leave the module recorded at the new version.
        $this->moduleManager->runComposerInstall($module);

        $migrator = new ModuleMigrator();
        $applied = [];
        $this->stepsStarted = false;

        try {
            // Apply the new on-disk schema before the data-migration steps; the admin Update button calls this action directly.
            $applied = $migrator->apply($module->key);

            if (class_exists($updaterClassDir)) {
                $updater = new $updaterClassDir($module->key);

                // An install that never recorded its version counts as the files' version, as the module list does.
                $currentVersion = $moduleGet->installedVersion ?? $newVersion;

                if (version_compare($newVersion, $currentVersion, '>')) {
                    $this->runUpdates($updater, $currentVersion, $newVersion, fn(string $version) => $this->updateDb(
                        $module,
                        $version,
                    ));
                }
            }

            ModuleMenu::adopt($module);

            $this->updateDb($module, $newVersion);
            $this->dispatchUpdateEvent($module);
        } catch (Throwable $e) {
            $this->undo($module->key, $moduleGet->installedVersion, $migrator, $applied, $e);
        }

        // Flushed first: the flush empties the deferred queue the schema refresh waits in.
        $this->flushCompiledTranslations();

        app(DatabaseConnection::class)->forceRefreshSchemaDeferred([$module->key]);
        WorkerRuntime::restartAllAfterRequest();

        return true;
    }

    /**
     * The schema this run applied is rolled back and the previous version recorded again, so the caller can put the
     * old files back. Data an update step changed has no undo: that failure is reported as such.
     *
     * @param array<int,string> $applied
     */
    private function undo(
        string $key,
        ?string $previousVersion,
        ModuleMigrator $migrator,
        array $applied,
        Throwable $failure,
    ): never {
        $undone = false;

        try {
            $rolledBack = $migrator->rollbackApplied($key, $applied);
            $row = Module::findOne(['key' => $key]);
            if ($row instanceof Module) {
                $row->installedVersion = $previousVersion;
                $row->save();
            }
            $undone = count($rolledBack) === count($applied);
        } catch (Throwable $e) {
            logs('modules')->error("Undo after the failed update of {$key} failed", ['exception' => $e]);
        }

        if (!$undone || $this->stepsStarted) {
            throw new ModuleUpdateNotUndoneException(
                "The update of {$key} failed, and the database changes it already made could not be undone: "
                    . $failure->getMessage(),
                0,
                $failure,
            );
        }

        throw $failure;
    }

    /**
     * @param (callable(string): void)|null $onStepDone persists each completed step's
     *        version, so a process killed part-way resumes after the last good step. A caught
     *        failure records the previous version again ({@see undo()}): a retry replays the steps.
     */
    protected function runUpdates(
        object $updater,
        string $currentVersion,
        string $newVersion,
        ?callable $onStepDone = null,
    ): void {
        $steps = [];

        foreach (get_class_methods($updater) as $method) {
            if (!preg_match('/^update_(\d+(?:_\d+)*)$/', $method, $matches)) {
                continue;
            }

            $version = str_replace('_', '.', $matches[1]);

            if (version_compare($version, $currentVersion, '>') && version_compare($version, $newVersion, '<=')) {
                $steps[$version] = $method;
            }
        }

        uksort($steps, static fn(string $a, string $b): int => version_compare($a, $b));

        foreach ($steps as $version => $method) {
            $this->stepsStarted = true;
            $updater->{$method}();

            if ($onStepDone !== null) {
                $onStepDone((string) $version);
            }
        }
    }

    protected function updateDb(ModuleInformation $moduleInformation, string $newVersion): void
    {
        $module = Module::findOne(['key' => $moduleInformation->key]);

        $module->installedVersion = $newVersion;

        $module->save();

        logs('modules')->info("Module {$module->key} was updated to version {$newVersion} in the Flute!");
    }

    protected function dispatchUpdateEvent(ModuleInformation $moduleInformation): void
    {
        $event = new \Flute\Core\ModulesManager\Events\ModuleUpdate($moduleInformation->key, $moduleInformation);

        events()->dispatch($event, \Flute\Core\ModulesManager\Events\ModuleUpdate::NAME);
    }
}
