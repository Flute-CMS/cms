<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager;

use Flute\Core\ModulesManager\Exceptions\ModuleDependencyException;
use Flute\Core\ModulesManager\Exceptions\ModuleNeedsAdaptationException;

/**
 * Brings up the modules a module depends on: installs and turns on those present on disk, deepest first.
 */
final class ModuleDependencyInstaller
{
    public function __construct(
        private readonly ModuleManager $manager,
        private readonly ModuleActions $actions = new ModuleActions(),
    ) {
    }

    /**
     * Module dependencies that are not running yet, deepest first; absent ones are listed too.
     *
     * @return list<string>
     */
    public function pending(ModuleInformation $module): array
    {
        $pending = [];
        $this->walk($module, $pending, [$module->key => true]);

        return $pending;
    }

    /**
     * Dependencies that are not on this site at all.
     *
     * @return list<string>
     */
    public function absent(ModuleInformation $module): array
    {
        return array_values(array_filter(
            $this->pending($module),
            fn(string $key): bool => !$this->manager->issetModule($key),
        ));
    }

    /**
     * Nothing is touched while a dependency is missing from disk or the module itself needs adaptation.
     *
     * @throws ModuleDependencyException
     * @throws ModuleNeedsAdaptationException
     */
    public function ensure(ModuleInformation $module): void
    {
        if ($module->needsAdaptation()) {
            throw ModuleNeedsAdaptationException::of($module->key);
        }

        $absent = $this->absent($module);
        if ($absent !== []) {
            throw new ModuleDependencyException('Required modules are not on this site: ' . implode(', ', $absent));
        }

        foreach ($this->pending($module) as $key) {
            if ($this->manager->getModule($key)->status === ModuleManager::NOTINSTALLED) {
                $this->actions->installModule($this->manager->getModule($key), $this->manager);
                $this->manager->refreshModules();
            }

            if ($this->manager->getModule($key)->status !== ModuleManager::ACTIVE) {
                $this->actions->activateModule($this->manager->getModule($key), $this->manager);
                $this->manager->refreshModules();
            }
        }
    }

    /**
     * @param list<string> $pending
     * @param array<string, true> $path keys on the way here, so a cycle stops instead of looping
     */
    private function walk(ModuleInformation $module, array &$pending, array $path): void
    {
        foreach (array_keys((array) ( $module->dependencies['modules'] ?? [] )) as $key) {
            $key = (string) $key;
            if (isset($path[$key]) || in_array($key, $pending, true)) {
                continue;
            }

            if ($this->manager->issetModule($key)) {
                $dependency = $this->manager->getModule($key);
                if ($dependency->status === ModuleManager::ACTIVE) {
                    continue;
                }
                $this->walk($dependency, $pending, $path + [$key => true]);
            }

            $pending[] = $key;
        }
    }
}
