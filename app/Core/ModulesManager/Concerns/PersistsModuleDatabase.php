<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Concerns;

use Flute\Core\Cache\CacheKeys;
use Flute\Core\Database\Entities\Module;
use Flute\Core\ModulesManager\Exceptions\ModuleNeedsAdaptationException;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Throwable;

/**
 * Module metadata in the database: cached or fresh loads, status sync, lazy row creation, tolerance of outages.
 */
trait PersistsModuleDatabase
{
    protected function forceReloadModulesFromDatabase(): void
    {
        try {
            $modules = Module::findAll();
        } catch (Throwable $e) {
            $this->useCachedModulesDatabase($e);
            $this->setCurrentStatusModules();

            return;
        }

        $this->databaseUnavailable = false;
        $this->modulesDatabase = $this->mapDatabaseModules($modules);

        cache()->set(CacheKeys::modulesAllDb(), $this->modulesDatabase, self::CACHE_TIME);

        $this->setCurrentStatusModules();
    }

    protected function loadModulesFromDatabase(): void
    {
        try {
            $this->modulesDatabase = cache()->callback(
                CacheKeys::modulesAllDb(),
                fn() => $this->mapDatabaseModules(Module::findAll()),
                self::CACHE_TIME,
            );
            $this->databaseUnavailable = false;
        } catch (Throwable $e) {
            $this->useCachedModulesDatabase($e);
        }

        $this->setCurrentStatusModules();
    }

    protected function setCurrentStatusModules(): void
    {
        $dbByKey = [];
        foreach ($this->modulesDatabase as $row) {
            $dbByKey[$row['key']] = $row;
        }

        $known = count($this->modulesDatabase);

        foreach ($this->modules as $module) {
            $moduleResult = $this->modules->get($module->key);

            if (!isset($dbByKey[$module->key])) {
                if ($this->databaseUnavailable) {
                    continue;
                }

                $this->createModuleInDatabase($module);

                foreach ($this->modulesDatabase as $added) {
                    if ($added['key'] === $module->key) {
                        $dbByKey[$module->key] = $added;
                    }
                }
            }

            if (isset($dbByKey[$module->key])) {
                $row = $dbByKey[$module->key];
                $moduleResult->createdAt = $row['createdAt'];
                $moduleResult->status = $row['status'];
                $moduleResult->installedVersion = $row['installedVersion'];
            }

            $this->modules->put($module->key, $moduleResult);
        }

        $switchedOff = $this->switchOffModulesNeedingAdaptation();

        // A row found or created here was missing from the cached list: without saving it, every request
        // until the list expired looked each such module up again, one query per module.
        if ($switchedOff || count($this->modulesDatabase) !== $known) {
            try {
                cache()->set(CacheKeys::modulesAllDb(), $this->modulesDatabase, self::CACHE_TIME);
            } catch (Throwable) {
                // @mago-expect lint:no-empty-catch-clause — the list is rebuilt from the database on expiry.
            }
        }
    }

    /**
     * A module written for Flute 1.x never boots: it reads as disabled even when its row cannot be written,
     * and the row is switched off once, so the warning is logged once.
     */
    protected function switchOffModulesNeedingAdaptation(): bool
    {
        $switched = false;

        foreach ($this->modules as $module) {
            if ($module->status !== ModuleManager::ACTIVE || !$module->needsAdaptation()) {
                continue;
            }

            $module->status = ModuleManager::DISABLED;

            if ($this->databaseUnavailable) {
                continue;
            }

            try {
                $row = Module::findOne(['key' => $module->key]);
                if ($row instanceof Module && $row->status === ModuleManager::ACTIVE) {
                    $row->status = ModuleManager::DISABLED;
                    $row->save();
                    logs('modules')->warning(
                        ModuleNeedsAdaptationException::of($module->key)->getMessage() . '. It was switched off.',
                    );
                }
            } catch (Throwable $e) {
                logs('modules')->warning("Module {$module->key} could not be switched off: " . $e->getMessage());

                continue;
            }

            foreach ($this->modulesDatabase as $i => $entry) {
                if ($entry['key'] === $module->key) {
                    $this->modulesDatabase[$i]['status'] = ModuleManager::DISABLED;
                    $switched = true;
                }
            }
        }

        return $switched;
    }

    protected function createModuleInDatabase(ModuleInformation $moduleInformation): void
    {
        if ($this->databaseUnavailable) {
            return;
        }

        $existing = Module::findOne(['key' => $moduleInformation->key]);
        if ($existing) {
            $this->modulesDatabase[] = [
                'key' => $existing->key,
                'createdAt' => $existing->createdAt,
                'status' => $existing->status,
                'installedVersion' => $existing->installedVersion,
            ];

            return;
        }

        $module = new Module();
        $module->key = $moduleInformation->key;
        $module->name = $moduleInformation->name;
        $module->description = $moduleInformation->description;
        $module->status = $moduleInformation->status;

        try {
            transaction($module)->run();
            logs('modules')->info("Module {$module->key} was initialized in database");

            $this->modulesDatabase[] = [
                'key' => $module->key,
                'createdAt' => $module->createdAt,
                'status' => $module->status,
                'installedVersion' => $module->installedVersion,
            ];
        } catch (Throwable $e) {
            if (str_contains($e->getMessage(), 'Duplicate entry')) {
                logs('modules')->warning(
                    "Module {$moduleInformation->key} already exists in database, skipping create",
                );

                $existing = Module::findOne(['key' => $moduleInformation->key]);
                if ($existing) {
                    $this->modulesDatabase[] = [
                        'key' => $existing->key,
                        'createdAt' => $existing->createdAt,
                        'status' => $existing->status,
                        'installedVersion' => $existing->installedVersion,
                    ];
                }

                return;
            }

            logs('modules')->error(
                "Module {$moduleInformation->key} could not be created in the database: " . $e->getMessage(),
            );
        }
    }

    /**
     * @param iterable<Module> $modules
     * @return list<array{key: string, createdAt: \DateTimeImmutable, status: string, installedVersion: ?string}>
     */
    protected function mapDatabaseModules(iterable $modules): array
    {
        return array_map(
            static fn(Module $m) => [
                'key' => $m->key,
                'createdAt' => $m->createdAt,
                'status' => $m->status,
                'installedVersion' => $m->installedVersion,
            ],
            iterator_to_array($modules, false),
        );
    }

    protected function useCachedModulesDatabase(Throwable $e): void
    {
        $this->databaseUnavailable = true;
        $cachedModules = [];

        try {
            $cachedModules = cache()->get(CacheKeys::modulesAllDb(), []);
        } catch (Throwable) {
            $cachedModules = [];
        }

        $this->modulesDatabase = is_array($cachedModules) ? $cachedModules : [];

        if (!$this->databaseFailureLogged) {
            logs('modules')->warning(
                'Module database lookup failed, using cached module metadata: ' . $e->getMessage(),
            );
            $this->databaseFailureLogged = true;
        }
    }
}
