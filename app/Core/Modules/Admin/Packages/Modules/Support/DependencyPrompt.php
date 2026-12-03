<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Support;

use Flute\Core\ModulesManager\ModuleDependencyInstaller;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;

/**
 * The confirm shown before a module goes up: it names the modules that will be installed and turned on with it.
 */
final class DependencyPrompt
{
    /** @return string|null null = nothing to bring up along with it */
    public static function confirm(ModuleInformation $module): ?string
    {
        $manager = app(ModuleManager::class);
        $pending = ( new ModuleDependencyInstaller($manager) )->pending($module);
        if ($pending === []) {
            return null;
        }

        $present = array_map($manager->getModule(...), array_filter($pending, $manager->issetModule(...)));
        ManifestTexts::load($present);

        $names = array_map(static fn(string $key): string => $manager->issetModule($key)
            ? $manager->getModule($key)->title()
            : $key, $pending);

        return __('admin-modules.confirmations.with_dependencies', [
            'module' => $module->title(),
            'modules' => implode(', ', $names),
        ]);
    }
}
