<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Update;

use Flute\Admin\Packages\Marketplace\Support\MarketplaceCatalog;
use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleDependencyInstaller;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Update\Updaters\ModuleCompatibilityChecker;

/** Modules a platform package requires, fetched from the platform and turned on before the package itself goes in. */
final class PackageDependencies
{
    public function __construct(
        private readonly ModuleManager $manager,
        private readonly ModuleActions $actions,
        private readonly ModuleCompatibilityChecker $versions,
    ) {
    }

    /**
     * @param array<array-key, mixed> $modules slug => version constraint
     * @param callable(string $slug, string $action): array{ok: bool, message: string, retry_after?: int, help_url?: string} $fetch
     * @param bool $enable turn on one the admin has off; an update leaves it off
     * @return array{ok: bool, message: string, retry_after?: int, help_url?: string}|null null = everything is in place
     */
    public function ensure(array $modules, callable $fetch, bool $enable): ?array
    {
        foreach ($modules as $slug => $constraint) {
            $slug = (string) $slug;
            $module = $this->find($slug);
            $onSite = $module !== null && $module->status !== ModuleManager::NOTINSTALLED;

            if (
                !$onSite
                || !$this->versions->satisfiesVersionConstraint((string) $module->version, (string) $constraint)
            ) {
                $result = $fetch($slug, $onSite ? 'update' : 'install');
                if (!$result['ok']) {
                    return isset($result['retry_after']) ? $result : $this->refusal($slug, $result);
                }
                $this->manager->refreshModules();
                $module = $this->find($slug);
            }

            if (( $enable || !$onSite ) && $module !== null && $module->status !== ModuleManager::ACTIVE) {
                ( new ModuleDependencyInstaller($this->manager, $this->actions) )->ensure($module);
                $this->actions->activateModule($module, $this->manager);
                $this->manager->refreshModules();
            }
        }

        return null;
    }

    private function find(string $slug): ?ModuleInformation
    {
        foreach ($this->manager->getModules() as $module) {
            if (strcasecmp((string) $module->key, $slug) === 0) {
                return $module;
            }
        }

        return null;
    }

    /**
     * @param array{ok: bool, message: string, help_url?: string} $result
     * @return array{ok: bool, message: string, help_url?: string}
     */
    private function refusal(string $slug, array $result): array
    {
        $result['message'] = __('admin-marketplace.errors.dependency_failed', [
            'module' => ( new MarketplaceCatalog() )->findByKey($slug)['name'] ?? $slug,
            'reason' => $result['message'],
        ]);

        return $result;
    }
}
