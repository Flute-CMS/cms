<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Queries;

use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Admin\Packages\Marketplace\Services\PlatformCatalogSource;
use Flute\Admin\Packages\Marketplace\Support\MarketplaceCatalog;
use Flute\Admin\Packages\Modules\Pages\ModuleViewPage;
use Flute\Admin\Packages\Modules\Support\DependencyPrompt;
use Flute\Admin\Packages\Modules\Support\ManifestTexts;
use Flute\Admin\UI\Shell\ModuleNav;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;

/**
 * Read model for the modules list. Modules are discovered on disk, so search, filter, sort and paging run in memory.
 */
final class ModuleListQuery
{
    /** Sort allow-list: public column key => ModuleInformation property. */
    private const SORT = [
        'name' => 'name',
        'version' => 'version',
        'status' => 'status',
    ];

    /** Group of the modules installed but without a sidebar row. */
    public const UNLISTED = 'unlisted';

    /** Group of the modules on disk that are not installed yet. */
    public const AVAILABLE = 'available';

    private ModuleManager $manager;

    /** @var array<string, array{version: string, slug: string}>|null lower-cased key => newer catalogue release */
    private ?array $updates = null;

    public function __construct(?ModuleManager $manager = null)
    {
        $this->manager = $manager ?? app(ModuleManager::class);
    }

    /**
     * Installed modules the Flute catalogue has a newer release of.
     *
     * @return array<string, array{version: string, slug: string}>
     */
    public function marketUpdates(): array
    {
        if ($this->updates !== null) {
            return $this->updates;
        }

        $this->updates = [];
        if (!PlatformCatalogSource::connected()) {
            return $this->updates;
        }

        foreach (( new MarketplaceCatalog() )->all() as $row) {
            if (!empty($row['needsUpdate'])) {
                $this->updates[mb_strtolower((string) $row['key'])] = [
                    'version' => (string) $row['version'],
                    'slug' => (string) $row['slug'],
                ];
            }
        }

        return $this->updates;
    }

    /**
     * Every matching module, unpaginated: the list is grouped by sidebar area.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(TableState $state): array
    {
        $modules = $this->filtered($state);

        $field = self::SORT[$state->sort() ?? ''] ?? 'status';
        $asc = strtoupper($state->direction()) === 'ASC';

        usort($modules, static function (ModuleInformation $a, ModuleInformation $b) use ($field, $asc): int {
            $cmp = $field === 'name'
                ? strcasecmp($a->title(), $b->title())
                : strcasecmp((string) ( $a->{$field} ?? '' ), (string) ( $b->{$field} ?? '' ));

            return $asc ? $cmp : -$cmp;
        });

        $areas = array_map(static fn(array $items): string => $items[0]->group, ModuleNav::contributions());

        return array_map(fn(ModuleInformation $module): array => $this->toRow($module, $areas), $modules);
    }

    /**
     * Apply free-text search and the status filter in memory.
     *
     * @return list<ModuleInformation>
     */
    private function filtered(TableState $state): array
    {
        $modules = array_values($this->manager->getModules()->all());
        ManifestTexts::load($modules);

        $q = trim($state->search());
        if ($q !== '') {
            $needle = mb_strtolower($q);
            $modules = array_values(array_filter(
                $modules,
                static fn(ModuleInformation $m) => (
                    str_contains(mb_strtolower($m->key), $needle)
                    || str_contains(mb_strtolower(__($m->name)), $needle)
                    || str_contains(mb_strtolower($m->title()), $needle)
                    || str_contains(mb_strtolower($m->name), $needle)
                    || str_contains(mb_strtolower(__($m->description)), $needle)
                ),
            ));
        }

        $status = (string) ( $state->filters()['status'] ?? '' );
        $wanted = match ($status) {
            'active' => ModuleManager::ACTIVE,
            'disabled' => ModuleManager::DISABLED,
            'not_installed' => ModuleManager::NOTINSTALLED,
            default => null,
        };
        if ($status === 'updates') {
            $updates = $this->marketUpdates();
            $modules = array_values(array_filter(
                $modules,
                static fn(ModuleInformation $m): bool => (
                    isset($updates[mb_strtolower($m->key)])
                    || $m->installedVersion !== null
                    && $m->installedVersion !== $m->version
                ),
            ));
        } elseif ($wanted !== null) {
            $modules = array_values(array_filter(
                $modules,
                static fn(ModuleInformation $m): bool => $m->status === $wanted,
            ));
        }

        return $modules;
    }

    /**
     * @param array<string, string> $areas module key => sidebar area of its row
     * @return array<string, mixed>
     */
    private function toRow(ModuleInformation $module, array $areas): array
    {
        $needsAdaptation = $module->needsAdaptation();
        $updatable =
            !$needsAdaptation
            && !$module->licenceWithheld
            && $module->status !== ModuleManager::NOTINSTALLED
            && $module->installedVersion !== null
            && $module->installedVersion !== $module->version;

        return [
            'id' => $module->key,
            'key' => $module->key,
            'name' => $module->title(),
            'area' => $module->status === ModuleManager::NOTINSTALLED
                ? self::AVAILABLE
                : $areas[$module->key] ?? self::UNLISTED,
            'description' => $module->description,
            'version' => $module->version,
            'installedVersion' => $module->installedVersion,
            'status' => $module->status,
            'needsAdaptation' => $needsAdaptation,
            'unlicensed' => $module->licenceWithheld,
            'updatable' => $updatable,
            'authors' => array_values(array_map('strval', $module->authors)),
            'homepage' => $module->url,
            '_href' => ModuleViewPage::url($module->key),
            'url' => ModuleViewPage::url($module->key),
            'dependencies' => array_keys((array) ( $module->dependencies['modules'] ?? [] )),
            'dependencyPrompt' => $module->status === ModuleManager::ACTIVE ? null : DependencyPrompt::confirm($module),
            'settings' => $module->status === ModuleManager::ACTIVE
                ? SettingsPlacement::moduleHref($module, AdminUI::context())
                : '',
            'market' => $this->marketUpdates()[mb_strtolower($module->key)] ?? null,
        ];
    }
}
