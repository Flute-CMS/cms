<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Concerns;

use Flute\Core\Cache\CacheKeys;
use Flute\Core\ModulesManager\Actions\ModuleDisable;
use Flute\Core\ModulesManager\Exceptions\ModuleDependencyException;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\Support\UserData;
use Flute\Core\Theme\ThemeManager;

/**
 * Dependency checks, service-provider ordering and the topological sort that drives both.
 */
trait ResolvesModuleDependencies
{
    protected function checkModulesDependencies(): void
    {
        static $checking = false;

        if ($checking) {
            return;
        }

        $stateHash = $this->dependencyStateHash();

        if (cache()->get('modules.dependencies.hash') === $stateHash) {
            return;
        }

        $checking = true;

        try {
            /** @var ThemeManager $themeManager */
            $themeManager = app(ThemeManager::class);

            // Repeats until nothing fails: a module that needs one disabled in this pass is checked again,
            // since the stored hash would otherwise vouch for it.
            do {
                $activeBefore = $this->activeModules->count();
                $modulesToDisable = [];

                foreach ($this->activeModules as $module) {
                    try {
                        $this->dependencyChecker->checkDependencies(
                            $module->dependencies,
                            $this->activeModules,
                            $themeManager->getThemeInfo(),
                        );
                    } catch (ModuleDependencyException $e) {
                        logs('modules')->emergency(
                            '[EMERGENCY MODULE SHUTDOWN] Flute module "' . $module->key . '" dependency check failed - '
                                . $e->getMessage(),
                        );
                        $modulesToDisable[] = $module;
                    }
                }

                if ($modulesToDisable === []) {
                    break;
                }

                foreach ($modulesToDisable as $module) {
                    ( new ModuleDisable(evenIfRequired: true) )->action($module, $this);
                }

                UserData::changedAll();

                cache()->delete(CacheKeys::modulesAllDb());
                cache()->delete('modules.dependencies.hash');

                $this->loadModulesFromDatabase();
                $this->setInstalledModules();
                $this->setNotInstalledModules();
                $this->setDisabledModules();
                $this->setActiveModules();

                $stateHash = $this->dependencyStateHash();
            } while ($this->activeModules->count() < $activeBefore);

            cache()->set('modules.dependencies.hash', $stateHash, self::CACHE_TIME);
        } finally {
            $checking = false;
        }
    }

    protected function setServiceProviders(): void
    {
        $providers = [];

        foreach ($this->topologicallySortModules($this->modules->all()) as $module) {
            foreach ($module->providers as $provider) {
                $providerClass = is_object($provider) && isset($provider->class) ? $provider->class : $provider;
                $order = is_object($provider) && isset($provider->order) ? $provider->order : 0;

                $providers[] = [
                    'class' => $providerClass,
                    'order' => $order,
                    'module' => $module->key,
                    'version' => (string) $module->version,
                    'active' => $module->status === self::ACTIVE,
                ];
            }
        }

        usort($providers, static fn($a, $b) => $a['order'] <=> $b['order']);

        $this->serviceProviders = $providers;
    }

    /**
     * Keyed by module versions, not just keys: updating B must re-run checks for modules requiring a minimum B.
     */
    protected function dependencyStateHash(): string
    {
        $state = [];
        foreach ($this->activeModules as $module) {
            $state[] = $module->key . '@' . $module->version;
        }
        sort($state);

        return md5(implode("\n", $state));
    }

    /**
     * @param array<ModuleInformation> $modules
     *
     * @return list<ModuleInformation>
     */
    public function topologicallySortModules(array $modules): array
    {
        $byKey = [];
        foreach ($modules as $module) {
            $byKey[$module->key] = $module;
        }

        $sorted = [];
        $visited = [];
        $visiting = [];
        $stack = [];
        $soft = [];
        $cycles = [];

        $visit = static function (string $key, bool $viaSuggest = false) use (
            &$visit,
            &$sorted,
            &$visited,
            &$visiting,
            &$stack,
            &$soft,
            &$cycles,
            $byKey,
        ): void {
            if (isset($visited[$key])) {
                return;
            }

            if (isset($visiting[$key])) {
                $start = array_search($key, $stack, true);
                // A loop through a suggestion is no error: two modules may each use the other when present.
                if ($viaSuggest || $start !== false && in_array(true, array_slice($soft, $start + 1), true)) {
                    return;
                }
                $chain = $start === false ? [$key] : array_slice($stack, $start);
                $chain[] = $key;
                $cycles[] = implode(' -> ', $chain);

                return;
            }

            $visiting[$key] = true;
            $stack[] = $key;
            $soft[] = $viaSuggest;
            $module = $byKey[$key] ?? null;

            if ($module !== null) {
                // module.json decodes to stdClass: without this cast the whole topo-sort silently becomes a no-op.
                $dependencies = (array) ( $module->dependencies['modules'] ?? [] );
                // A suggested module is never required; when it is there, it boots first.
                $suggested = (array) ( $module->dependencies['suggests'] ?? [] );
                $suggested = array_is_list($suggested) ? $suggested : array_keys($suggested);
                foreach (array_keys($dependencies) as $dependencyKey) {
                    if (is_string($dependencyKey) && isset($byKey[$dependencyKey])) {
                        $visit($dependencyKey);
                    }
                }
                foreach ($suggested as $dependencyKey) {
                    if (is_string($dependencyKey) && isset($byKey[$dependencyKey])) {
                        $visit($dependencyKey, true);
                    }
                }
            }

            array_pop($stack);
            array_pop($soft);
            unset($visiting[$key]);
            $visited[$key] = true;

            if ($module !== null) {
                $sorted[] = $module;
            }
        };

        foreach (array_keys($byKey) as $key) {
            $visit($key);
        }

        // A dependency cycle is an error, not an arbitrary order. Prod boots and logs; debug fails fast so it never ships.
        if ($cycles !== []) {
            if (function_exists('logs')) {
                logs('modules')->error('Module dependency cycle detected: ' . implode('; ', array_unique($cycles)));
            }

            if (function_exists('is_debug') && is_debug()) {
                throw new ModuleDependencyException(
                    'Module dependency cycle detected: ' . implode('; ', array_unique($cycles)),
                );
            }
        }

        return $sorted;
    }
}
