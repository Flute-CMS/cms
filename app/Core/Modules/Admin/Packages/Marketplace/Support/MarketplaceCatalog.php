<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace\Support;

use Flute\Admin\Packages\Marketplace\Services\MarketplaceService;
use Flute\Admin\Packages\Marketplace\Services\ModuleCategoryService;
use Flute\Core\ModulesManager\ModuleManager;
use Throwable;

/**
 * Read model for the catalogue (modules and themes): external API rows merged with local install state, filtered in memory.
 *
 * One row per product. `state` is the single lifecycle answer views key off: update, active, disabled, incompatible, available.
 */
final class MarketplaceCatalog
{
    use Concerns\NormalizesCatalogRows;

    public const KIND_MODULE = 'module';

    public const KIND_THEME = 'theme';

    private MarketplaceService $service;

    private ModuleManager $modules;

    private ModuleCategoryService $categories;

    /** @var list<array<string, mixed>>|null */
    private ?array $rows = null;

    public function __construct(?MarketplaceService $service = null, ?ModuleManager $modules = null)
    {
        $this->service = $service ?? app(MarketplaceService::class);
        $this->modules = $modules ?? app(ModuleManager::class);
        $this->categories = new ModuleCategoryService();
    }

    /**
     * The full normalized module catalogue, local state merged in.
     *
     * @return list<array<string, mixed>>
     */
    public function all(bool $force = false): array
    {
        if (!$force && $this->rows !== null) {
            return $this->rows;
        }

        try {
            $raw = $this->service->getModules($force);
        } catch (Throwable $e) {
            logs()->warning('Marketplace catalog fetch failed: ' . $e->getMessage());

            return [];
        }

        return $this->rows = $this->normalizeList($raw, self::KIND_MODULE);
    }

    /**
     * The normalized theme catalogue (empty while the platform publishes none).
     *
     * @return list<array<string, mixed>>
     */
    public function themes(bool $force = false): array
    {
        try {
            return $this->normalizeList($this->service->getThemes($force), self::KIND_THEME);
        } catch (Throwable $e) {
            logs()->warning('Marketplace themes fetch failed: ' . $e->getMessage());

            return [];
        }
    }

    /** @return array<string, mixed>|null */
    public function findBySlug(string $slug, bool $force = false): ?array
    {
        return $this->find($this->all($force), $slug);
    }

    /** @return array<string, mixed>|null */
    public function findTheme(string $slug): ?array
    {
        return $this->find($this->themes(), $slug);
    }

    /** Market row of an installed module, matched by its local key (case-insensitive). */
    public function findByKey(string $key): ?array
    {
        foreach ($this->all() as $row) {
            if (strcasecmp((string) $row['key'], $key) === 0 || strcasecmp((string) $row['slug'], $key) === 0) {
                return $row;
            }
        }

        return null;
    }

    public function keyForIdentity(string $identity): string
    {
        $identity = $this->sanitizeSlug($identity);
        if ($identity === '') {
            return '';
        }

        foreach ($this->all() as $row) {
            if (( $row['slug'] ?? '' ) === $identity || ( $row['key'] ?? '' ) === $identity) {
                return (string) ( $row['key'] ?? $identity );
            }
        }

        return $identity;
    }

    /**
     * One module plus what only its page needs (gallery, requirements,
     * versions). Kept out of {@see all()} so lists never pay per-item calls.
     *
     * @return array<string, mixed>|null
     */
    public function detail(string $slug): ?array
    {
        $row = $this->findBySlug($slug);

        return $row === null ? null : $this->enrich($row);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function enrich(array $row): array
    {
        $raw = [];
        $versions = [];
        $page = [];

        try {
            $raw = $this->service->getModuleBySlug((string) $row['slug']);
            $versions = $this->service->getModuleVersions((string) $row['slug']);
            $page = $this->service->getModulePage((string) $row['slug']);
        } catch (Throwable $e) {
            logs()->warning('Marketplace detail fetch failed: ' . $e->getMessage());
        }

        $row['page'] = MarketPage::from(
            $page,
            app()->getLang(),
            (string) config('platform.api_base_url', ''),
            MarketPage::configuredHosts(),
        );
        $row['page']['needs'] = array_map(
            fn(string $slug, string $constraint): array => $this->related($slug, $constraint),
            array_keys($row['page']['requires']['modules']),
            $row['page']['requires']['modules'],
        );
        $row['page']['suggests'] = array_map(fn(array $s): array => $this->related(
            $s['slug'],
            $s['constraint'],
            $s['name'],
        ), $row['page']['suggests']);
        $row['gallery'] = $this->gallery($raw + ['primaryImage' => $row['cover']]);
        $row['requires'] = $this->requirements($raw);
        $row['versions'] = self::withNotes(array_values(array_filter($versions, 'is_array')), $row['page']['versions']);

        return $row;
    }

    /**
     * A module the page names: linked to its own page when the catalogue lists it.
     *
     * @return array{name: string, constraint: string, href: ?string}
     */
    private function related(string $slug, string $constraint, string $name = ''): array
    {
        $row = $this->find($this->all(), $slug);

        return [
            'name' => (string) ( $row['name'] ?? ( $name !== '' ? $name : $slug ) ),
            'constraint' => $constraint,
            'href' => $row === null ? null : (string) url('/admin/marketplace/' . rawurlencode((string) $row['slug'])),
        ];
    }

    /**
     * The page lists stable releases with their notes; a newer release of another channel from the list stays on top.
     *
     * @param list<array<array-key, mixed>> $versions newest first
     * @param list<array{version: string, date: string, changes: string}> $notes newest first
     * @return list<array<array-key, mixed>>
     */
    private static function withNotes(array $versions, array $notes): array
    {
        if ($notes === []) {
            return array_slice($versions, 0, 30);
        }

        $newer = array_filter($versions, static fn(array $v): bool => version_compare(
            (string) ( $v['version'] ?? '' ),
            $notes[0]['version'],
            '>',
        ));

        return array_slice([...$newer, ...$notes], 0, 30);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, mixed>|null
     */
    private function find(array $rows, string $slug): ?array
    {
        $slug = $this->sanitizeSlug($slug);
        foreach ($slug === '' ? [] : $rows as $row) {
            if (( $row['slug'] ?? '' ) === $slug) {
                return $row;
            }
        }

        return null;
    }
}
