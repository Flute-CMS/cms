<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Actions\Concerns;

use Flute\Core\ModulesManager\Exceptions\ModuleDependencyException;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Theme\ThemeManager;

/**
 * Dependency checks for install, activate and update; relies on the action's $moduleManager and, from
 * {@see GuardsModuleLifecycle}, currentStatuses().
 */
trait ChecksModuleDependencies
{
    protected function checkModuleDependencies(ModuleInformation $module): void
    {
        $statuses = $this->currentStatuses();

        try {
            /** @var ThemeManager $themeManager */
            $themeManager = app(ThemeManager::class);

            $this->moduleManager->getModuleDependencies()->checkDependencies(
                $module->dependencies,
                // A module switched off by another process since the manager loaded no longer counts.
                $this->moduleManager
                    ->getActive()
                    ->filter(static fn($active, $key) => ( $statuses[$key] ?? null ) === ModuleManager::ACTIVE),
                $themeManager->getThemeInfo(),
            );
        } catch (ModuleDependencyException $e) {
            logs('modules')->emergency(
                'Flute module "' . $module->key . '" dependency check failed - ' . $e->getMessage(),
            );

            throw new ModuleDependencyException($e->getMessage());
        }
    }
}
