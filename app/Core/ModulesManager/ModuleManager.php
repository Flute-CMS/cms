<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager;

use Exception;
use Flute\Core\Cache\CacheKeys;
use Flute\Core\Composer\ComposerManager;
use Flute\Core\Database\Entities\Module;
use Flute\Core\ModulesManager\Concerns\PersistsModuleDatabase;
use Flute\Core\ModulesManager\Concerns\ResolvesModuleDependencies;
use Flute\Core\ModulesManager\Concerns\WithholdsUnlicensedModules;
use Flute\Core\ModulesManager\Events\ModuleRegistered;
use Flute\Core\Template\CachingViewFinder;
use Illuminate\Support\Collection;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Throwable;

class ModuleManager
{
    use PersistsModuleDatabase;
    use ResolvesModuleDependencies;
    use WithholdsUnlicensedModules;

    public const ACTIVE = 'active';

    public const DISABLED = 'disabled';

    public const NOTINSTALLED = 'notinstalled';

    public const INSTALLED = 'installed';

    protected const CACHE_TIME = 60 * 60;

    public Collection $installedModules;

    public Collection $notInstalledModules;

    public Collection $disabledModules;

    public Collection $activeModules;

    protected Collection $modules;

    protected string $modulesPath;

    protected array $modulesJson;

    protected array $modulesDatabase;

    protected array $serviceProviders;

    protected bool $databaseUnavailable = false;

    protected bool $databaseFailureLogged = false;

    protected bool $performance;

    protected ?ModuleDependencies $dependencyChecker;

    protected ?EventDispatcher $eventDispatcher;

    protected bool $initialized = false;

    public function __construct(ModuleDependencies $dependencyChecker, EventDispatcher $eventDispatcher)
    {
        if (!is_installed()) {
            return;
        }

        $this->eventDispatcher = $eventDispatcher;
        $this->modulesPath = path('app/Modules');
        $this->ensureModulesDirectoryExists();
        $this->performance = (bool) is_performance();
        $this->dependencyChecker = $dependencyChecker;

        $this->modules = collect();
        $this->activeModules = collect();
        $this->disabledModules = collect();
        $this->notInstalledModules = collect();
        $this->installedModules = collect();
    }

    public function initialize(): void
    {
        if ($this->initialized || !is_installed()) {
            return;
        }

        $this->registerModulesAutoload();
        $this->loadModulesJson();
        $this->loadModulesCollections();
        $this->loadModulesFromDatabase();
        $this->setInstalledModules();
        $this->setNotInstalledModules();
        $this->setDisabledModules();
        $this->setActiveModules();
        $this->checkModulesDependencies();
        $this->withholdUnlicensedModules();
        $this->setServiceProviders();

        $this->initialized = true;

        $this->registerModules();
    }

    public function getModuleDependencies(): ModuleDependencies
    {
        $this->initialize();

        return $this->dependencyChecker;
    }

    public function getActive(): Collection
    {
        $this->initialize();

        return $this->activeModules;
    }

    public function getModuleJson(string $key): string
    {
        $this->initialize();

        if (!isset($this->modulesJson[$key])) {
            throw new Exception("Module {$key} wasn't found");
        }

        return $this->modulesJson[$key];
    }

    public function getModule(string $key): ModuleInformation
    {
        $this->initialize();

        if (!$this->issetModule($key)) {
            throw new Exception("Module {$key} wasn't found");
        }

        return $this->modules->get($key);
    }

    public function issetModule(string $key): bool
    {
        $this->initialize();

        return $this->modules->offsetExists($key);
    }

    /**
     * @param bool $filesChanged false for a plain re-scan of the list: resetting opcache throws away every compiled
     *                           file of the site, which only a lifecycle step that wrote module or vendor files needs
     */
    public function refreshModules(bool $filesChanged = true): void
    {
        $this->clearCache();

        $this->forceReloadModulesJson($filesChanged);
        $this->forceReloadModulesCollections();
        $this->forceReloadModulesFromDatabase();
        $this->setInstalledModules();
        $this->setNotInstalledModules();
        $this->setDisabledModules();
        $this->setActiveModules();
        $this->checkModulesDependencies();
        $this->withholdUnlicensedModules();
        $this->setServiceProviders();
    }

    public function recordInstalledVersion(string $key, string $version): void
    {
        $row = Module::findOne(['key' => $key]);
        if ($row instanceof Module) {
            $row->installedVersion = $version;
            $row->save();
        }
    }

    /**
     * Runs composer install only when the module ships a composer.json, or when forced (uninstall, where its directory is gone).
     *
     * @param ModuleInformation|null $module Module to check for composer.json
     * @param bool $forceUpdate Force update regardless of composer.json existence
     * @return bool Whether composer update was executed
     */
    public function runComposerInstall(?ModuleInformation $module = null, bool $forceUpdate = false): bool
    {
        if ($forceUpdate || $module === null) {
            app(ComposerManager::class)->install();

            return true;
        }

        $composerJsonPath = path('app/Modules/' . $module->key . '/composer.json');

        if (!fs()->exists($composerJsonPath)) {
            return false;
        }

        $unlocked = ComposerManager::unlockedRequirements($composerJsonPath, path('composer.lock'));
        $unlocked === []
            ? app(ComposerManager::class)->install()
            : app(ComposerManager::class)->updatePackages($unlocked);

        return true;
    }

    public function getModules(): Collection
    {
        $this->initialize();

        return $this->modules;
    }

    /** Title of the module a stored key belongs to, in any letter case; the key itself when no such module is left. */
    public function titleOf(string $key): string
    {
        foreach ($this->getModules() as $module) {
            if (strcasecmp((string) $module->key, $key) === 0) {
                return $module->title();
            }
        }

        return $key;
    }

    public function clearCache(): void
    {
        cache()->delete('flute.modules.collection');
        cache()->delete(CacheKeys::modulesAllDb());
        cache()->delete('flute.modules.json');
        CachingViewFinder::bump();
        $this->invalidateCompiledRouteCaches();
    }

    protected function invalidateCompiledRouteCaches(): void
    {
        \Flute\Core\Router\CompiledRouteDumper::forget();
    }

    public function registerModules(): void
    {
        $this->initialize();

        ModuleRegister::registerServiceProviders($this->serviceProviders);
    }

    public function forceReloadModulesJson(bool $resetOpcache = true): void
    {
        clearstatcache(true);

        if ($resetOpcache && function_exists('opcache_reset')) {
            @opcache_reset();
        }

        $this->modulesJson = ModuleFinder::getAllJson($this->modulesPath);
    }

    protected function forceReloadModulesCollections(): void
    {
        $collection = collect();

        foreach ($this->modulesJson as $moduleName => $modulePath) {
            if (!is_file($modulePath)) {
                logs('modules')->warning("Skipping module {$moduleName}: module.json missing at {$modulePath}");

                continue;
            }

            try {
                $moduleInformation = ModuleInformation::fromPath($modulePath, $moduleName);
            } catch (Throwable $e) {
                logs('modules')->warning("Skipping module {$moduleName}: " . $e->getMessage(), [
                    'exception' => $e,
                ]);

                continue;
            }

            $this->createModuleInCollection($moduleName, $moduleInformation);
            $collection->put($moduleName, $moduleInformation);
        }

        $this->modules = $collection;

        cache()->set('flute.modules.collection', $this->modules, self::CACHE_TIME);
    }

    protected function registerModulesAutoload(): void
    {
        $loader = app()->getLoader();

        $loader->addPsr4('Flute\\Modules\\', $this->modulesPath . DIRECTORY_SEPARATOR);
    }

    protected function setInstalledModules(): void
    {
        $this->installedModules = $this->filterModules(self::NOTINSTALLED, true);
    }

    protected function setActiveModules(): void
    {
        $this->activeModules = $this->filterModules(self::ACTIVE);
    }

    protected function setDisabledModules(): void
    {
        $this->disabledModules = $this->filterModules(self::DISABLED);
    }

    protected function setNotInstalledModules(): void
    {
        $this->notInstalledModules = $this->filterModules(self::NOTINSTALLED);
    }

    protected function ensureModulesDirectoryExists(): void
    {
        if (is_dir($this->modulesPath)) {
            return;
        }

        try {
            fs()->mkdir($this->modulesPath, 0o755);
        } catch (Throwable $e) {
            logs('modules')->warning('Unable to create modules directory: ' . $e->getMessage());
        }
    }

    protected function loadModulesJson(): void
    {
        $this->modulesJson = cache()->callback(
            'flute.modules.json',
            fn() => ModuleFinder::getAllJson($this->modulesPath),
            self::CACHE_TIME,
        );

        // A folder added or removed changes the directory's mtime: the list is compared with the disk then, not per request.
        $changed = (int) @filemtime($this->modulesPath);
        if ($changed > 0 && cache()->get('flute.modules.json.checked') === $changed) {
            return;
        }

        $removed = false;
        foreach ($this->modulesJson as $moduleName => $jsonPath) {
            if (!is_file($jsonPath)) {
                unset($this->modulesJson[$moduleName]);
                $removed = true;
            }
        }

        if ($removed) {
            cache()->delete('flute.modules.json');
            cache()->delete('flute.modules.collection');
            $this->modulesJson = ModuleFinder::getAllJson($this->modulesPath);
        }

        if ($changed < ( time() - 2 )) {
            cache()->set('flute.modules.json.checked', $changed, self::CACHE_TIME);
        }
    }

    protected function loadModulesCollections(): void
    {
        $this->modules = cache()->callback(
            'flute.modules.collection',
            function () {
                $collection = collect();

                foreach ($this->modulesJson as $moduleName => $modulePath) {
                    if (!is_file($modulePath)) {
                        logs('modules')->warning("Skipping module {$moduleName}: module.json missing at {$modulePath}");

                        continue;
                    }

                    try {
                        $moduleInformation = ModuleInformation::fromPath($modulePath, $moduleName);
                    } catch (Throwable $e) {
                        logs('modules')->warning("Skipping module {$moduleName}: " . $e->getMessage(), [
                            'exception' => $e,
                        ]);

                        continue;
                    }

                    $this->createModuleInCollection($moduleName, $moduleInformation);
                    $collection->put($moduleName, $moduleInformation);
                }

                return $collection;
            },
            self::CACHE_TIME,
        );
    }

    protected function createModuleInCollection(string $moduleName, ModuleInformation $moduleInformation): void
    {
        $this->eventDispatcher->dispatch(new ModuleRegistered($moduleName, $moduleInformation), ModuleRegistered::NAME);

        $this->modules->put($moduleName, $moduleInformation);
    }

    protected function filterModules(string $status, bool $notEqual = false): Collection
    {
        return $this->modules->filter(static fn(ModuleInformation $module) => $notEqual
            ? $module->status !== $status
            : $module->status === $status);
    }
}
