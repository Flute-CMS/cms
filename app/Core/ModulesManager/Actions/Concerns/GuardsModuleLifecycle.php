<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Actions\Concerns;

use Flute\Core\ModulesManager\Exceptions\ModuleDependencyException;
use Flute\Core\ModulesManager\ModuleFinder;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Support\LifecycleLock;
use RuntimeException;

/**
 * Module keys reach paths and class names, so every action validates them. The lifecycle lock serializes them.
 */
trait GuardsModuleLifecycle
{
    private const MODULE_KEY = '/^[A-Za-z][A-Za-z0-9_]*$/';

    protected function guardModuleKey(string $key): void
    {
        if (!preg_match(self::MODULE_KEY, $key)) {
            throw new RuntimeException("Invalid module key '{$key}'");
        }
    }

    /**
     * A module another active module requires stays on: switched off or removed, it would leave that one running on
     * missing services and tables. What each one requires is read from its module.json now, under the lifecycle lock:
     * another process may have updated it since this manager loaded. A manifest that cannot be read counts as requiring.
     *
     * @param array<string, string> $statuses {@see currentStatuses()}
     * @throws ModuleDependencyException
     */
    protected function guardNoActiveDependents(ModuleInformation $module, array $statuses): void
    {
        $manifests = ModuleFinder::getAllJson(path('app/Modules'));
        $dependents = [];

        foreach ($statuses as $key => $status) {
            $key = (string) $key;
            if ($status !== ModuleManager::ACTIVE || $key === $module->key || !isset($manifests[$key])) {
                continue;
            }

            $required = self::requiredModules($manifests[$key]);
            if ($required === null || array_key_exists($module->key, $required)) {
                $dependents[] = $key;
            }
        }

        if ($dependents !== []) {
            $names = array_map(static function (string $key) use ($manifests): string {
                try {
                    return ( new ModuleInformation((string) file_get_contents($manifests[$key]), $key) )->title();
                } catch (\Throwable) {
                    return $key;
                }
            }, $dependents);

            throw new ModuleDependencyException(__('admin-modules.messages.required_by', [
                'modules' => implode(', ', $names),
            ]));
        }
    }

    /** @return null|array<array-key, mixed> the modules a module.json requires; null when it does not read */
    private static function requiredModules(string $manifest): ?array
    {
        $json = @file_get_contents($manifest);
        $data = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($data)) {
            return null;
        }

        $required = $data['dependencies']['modules'] ?? [];

        return is_array($required) ? $required : null;
    }

    /**
     * Statuses as stored now, read under the lifecycle lock: the manager's snapshot predates it, and another process
     * may have switched a module on or off since.
     *
     * @return array<string, string> module key => status
     */
    protected function currentStatuses(): array
    {
        $statuses = [];
        foreach (db()->select('key', 'status')->from('modules')->fetchAll() as $row) {
            $statuses[(string) $row['key']] = (string) $row['status'];
        }

        return $statuses;
    }

    protected function withLifecycleLock(string $operation, callable $callback): bool
    {
        /** @var LifecycleLock $lock */
        $lock = app(LifecycleLock::class);

        // Shared singleton: if an outer operation already holds it, run inline; releasing would drop the outer lock.
        if ($lock->isHeldByThisInstance()) {
            return $callback();
        }

        $lock->acquireOrFail($operation);

        try {
            return $callback();
        } finally {
            $lock->release();
        }
    }
}
