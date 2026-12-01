<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager;

use Composer\InstalledVersions;
use Flute\Core\App;
use Flute\Core\Database\Entities\Theme;
use Flute\Core\ModulesManager\Exceptions\ModuleDependencyException;
use Flute\Core\Update\Updaters\ModuleCompatibilityChecker;
use Illuminate\Support\Collection;

class ModuleDependencies
{
    protected array $dependencies;

    protected Collection $activeModules;

    protected Theme $activeTheme;

    /**
     * @param array $dependencies     The module dependencies.
     * @param Collection $activeModules    The collection of active modules.
     * @param Theme $activeTheme  The actived theme.
     *
     * @throws ModuleDependencyException If a dependency requirement is not met.
     */
    public function checkDependencies(
        array $dependencies,
        Collection $activeModules,
        Theme $activeTheme,
    ): void {
        $this->dependencies = $dependencies;
        $this->activeModules = $activeModules;
        $this->activeTheme = $activeTheme;

        $this->checkPhpDependencies();
        $this->checkExtensionsDependencies();
        $this->checkComposerPackageDependencies();
        $this->checkModulesDependencies();
        $this->checkFluteDependencies();
        $this->checkTemplateDependencies();
    }

    /**
     * @throws ModuleDependencyException If the required PHP version is not met.
     */
    protected function checkPhpDependencies(): void
    {
        if (isset($this->dependencies['php'])) {
            if (!$this->satisfies(PHP_VERSION, (string) $this->dependencies['php'])) {
                throw new ModuleDependencyException(
                    'PHP version ' . $this->dependencies['php'] . ' or higher is required.',
                );
            }
        }
    }

    /**
     * @throws ModuleDependencyException If a required module version is not met.
     */
    protected function checkModulesDependencies(): void
    {
        if (isset($this->dependencies['modules'])) {
            foreach ($this->dependencies['modules'] as $module => $version) {
                if (
                    !$this->activeModules->offsetExists($module)
                    || !$this->satisfies((string) $this->activeModules->get($module)->version, (string) $version)
                ) {
                    throw new ModuleDependencyException("Module {$module} version {$version} or higher is required.");
                }
            }
        }
    }

    /**
     * @throws ModuleDependencyException If the required Flute version is not met.
     */
    protected function checkFluteDependencies(): void
    {
        if (isset($this->dependencies['flute'])) {
            if (!$this->satisfies(App::VERSION, (string) $this->dependencies['flute'])) {
                throw new ModuleDependencyException(
                    'Flute version ' . $this->dependencies['flute'] . ' or higher is required.',
                );
            }
        }
    }

    /**
     * @throws ModuleDependencyException If a required template version is not met.
     */
    protected function checkTemplateDependencies(): void
    {
        if (isset($this->dependencies['theme'])) {
            $theme = (array) $this->dependencies['theme'];
            $key = array_key_first($theme);

            if ($key === null) {
                return;
            }

            $version = (string) $theme[$key];

            if ($this->activeTheme->key !== $key || !$this->satisfies((string) $this->activeTheme->version, $version)) {
                throw new ModuleDependencyException("Theme {$key} version {$version} or higher is required.");
            }
        }
    }

    /**
     * @throws ModuleDependencyException If a required PHP extension is not loaded.
     */
    protected function checkExtensionsDependencies(): void
    {
        if (isset($this->dependencies['extensions'])) {
            foreach ($this->dependencies['extensions'] as $extension) {
                if (!extension_loaded($extension)) {
                    throw new ModuleDependencyException("PHP extension {$extension} is required.");
                }
            }
        }
    }

    /**
     * @throws ModuleDependencyException If a required Composer package version is not met.
     */
    protected function checkComposerPackageDependencies(): void
    {
        if (isset($this->dependencies['composer'])) {
            foreach ($this->dependencies['composer'] as $package => $version) {
                if (
                    !InstalledVersions::isInstalled($package)
                    || !$this->satisfies((string) InstalledVersions::getVersion($package), (string) $version)
                ) {
                    throw new ModuleDependencyException(
                        "Composer package {$package} version {$version} or higher is required.",
                    );
                }
            }
        }
    }

    private function satisfies(string $version, string $constraint): bool
    {
        return ( new ModuleCompatibilityChecker() )->satisfiesVersionConstraint($version, $constraint);
    }
}
