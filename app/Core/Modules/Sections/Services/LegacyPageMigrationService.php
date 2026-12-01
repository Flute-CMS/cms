<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Services;

use Flute\Core\Database\Entities\Page;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Page\Controllers\PageController;
use Flute\Core\Modules\Page\Services\WidgetManager;
use Flute\Core\Modules\Sections\Services\Concerns\ConvertsLegacyBlocks;
use Flute\Core\Modules\Sections\Services\Concerns\ResolvesMigrationRecords;
use Flute\Core\Router\Contracts\RouterInterface;

/**
 * Converts legacy `Page/PageBlock` into SectionPage.
 *
 * - route→slug is deterministic (routeToSlug); block order is (y,x) from gridstack;
 * - Editor without block conditions/permissions → rich-text (markdown→HTML via
 *   the widget parser); other blocks → legacy-widget with opaque payload;
 * - 'Content' is a legacy-theme layout slot, does not exist in sections: skip to report; a page on a route
 *   a controller serves only framed it and stays legacy (conflict module_route);
 * - idempotency via stable unique legacy_page_id; migration/cutover state on
 *   SectionPage.migrationState;
 * - conflicts (slug reserved/taken, unconvertible route) → report WITHOUT write
 *   and without disabling the legacy route;
 * - section route is enabled atomically AFTER publish + parity-check (slug map
 *   resolves the fresh page); rollback restores the legacy route; SectionPage
 *   is not deleted (unpublish + rolled_back).
 *
 * Report row (ReportRow): {legacy_id, route, slug, action, status,
 * section_page_id, sections, conflicts, skipped_widgets, missing_widgets}.
 */
final class LegacyPageMigrationService
{
    use ConvertsLegacyBlocks;
    use ResolvesMigrationRecords;

    public const CONFLICT_SLUG_RESERVED = 'slug_reserved';
    public const CONFLICT_SLUG_TAKEN = 'slug_taken';
    public const CONFLICT_UNCONVERTIBLE_ROUTE = 'unconvertible_route';
    public const CONFLICT_MODULE_ROUTE = 'module_route';

    public function __construct(
        private readonly SectionPageService $pages,
        private readonly SlugMap $slugMap,
        private readonly ReservedSlugRegistry $reserved,
        private readonly WidgetManager $widgets,
        private readonly LegacyBlockConverters $converters,
        private readonly RouterInterface $router,
    ) {
    }

    /**
     * Deterministic route to slug; null when the route cannot convert (conflict unconvertible_route).
     */
    public static function routeToSlug(string $route): ?string
    {
        $slug = strtolower(trim($route));
        $slug = trim($slug, '/');
        if ($slug === '') {
            return 'home';
        }
        $slug = str_replace('/', '-', $slug);
        $slug = (string) preg_replace('/[^a-z0-9-]+/', '', $slug);
        $slug = (string) preg_replace('/-{2,}/', '-', $slug);
        $slug = trim($slug, '-');
        if ($slug === '' || strlen($slug) > 64) {
            return null;
        }

        return preg_match('/^[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?$/', $slug) === 1 ? $slug : null;
    }

    /**
     * Convert legacy pages. $write=false — dry-run: report only, no DB writes.
     * $write=true: create→publish→parity→cutover per page, idempotent on
     * legacy_page_id; rolled_back pages are skipped (operator rollback is not undone).
     *
     * @return list<array<string, mixed>> report rows (one per legacy page)
     */
    public function migrate(bool $write = false, ?int $onlyLegacyId = null): array
    {
        // converter reads FRESH legacy rows: process heap may hold Page with
        // empty blocks (fixtures/saves created in this process)
        self::cleanOrmHeap();

        $report = [];
        foreach ($this->legacyPages($onlyLegacyId) as $page) {
            $report[] = $write ? $this->migrateOne($page) : $this->planOne($page);
        }

        return $report;
    }

    public function claim(int $sectionPageId, int $legacyPageId): bool
    {
        self::cleanOrmHeap();

        $owner = self::fetchSectionPageByLegacyId($legacyPageId);
        if ($owner !== null && $owner->id !== $sectionPageId) {
            return false;
        }

        $this->setMigrationColumns($sectionPageId, [
            'legacy_page_id' => $legacyPageId,
            'migration_state' => SectionPage::MIGRATION_CUTOVER,
        ]);
        $this->invalidateRouteCaches(self::fetchLegacyRoute($legacyPageId));

        return true;
    }

    /**
     * Rollback-safe restore of the legacy route: SectionPage is NOT deleted,
     * unpublish runs (section route off), state → rolled_back, both route-map/caches
     * invalidated. Idempotent.
     *
     * @return array<string, mixed>
     */
    public function rollback(int $legacyPageId): array
    {
        self::cleanOrmHeap();

        $base = [
            'legacy_id' => $legacyPageId,
            'action' => 'nothing',
            'status' => null,
            'section_page_id' => null,
        ];

        $sp = self::fetchSectionPageByLegacyId($legacyPageId);
        if ($sp === null) {
            return $base;
        }

        $base['section_page_id'] = $sp->id;
        $base['status'] = $sp->migrationState;

        if ($sp->migrationState === SectionPage::MIGRATION_ROLLED_BACK) {
            $base['action'] = 'already_rolled_back';

            return $base;
        }

        if ($sp->migrationState === SectionPage::MIGRATION_CUTOVER && $sp->published !== null) {
            // turn section route off before restoring legacy route (service CAS branch)
            $this->pages->unpublish($sp->id, $sp->revision);
        }

        $this->setMigrationColumns($sp->id, ['migration_state' => SectionPage::MIGRATION_ROLLED_BACK]);
        $this->invalidateRouteCaches(self::fetchLegacyRoute($legacyPageId));

        $base['action'] = 'rolled_back';
        $base['status'] = SectionPage::MIGRATION_ROLLED_BACK;

        return $base;
    }

    /** @return array<string, mixed> */
    private function planOne(Page $page): array
    {
        $row = $this->baseRow($page);
        $row['action'] = 'dry-run';

        $existing = self::fetchSectionPageByLegacyId($page->id);
        if ($existing !== null) {
            $row['action'] = 'dry-run-existing';
            $row['status'] = $existing->migrationState;
            $row['section_page_id'] = $existing->id;

            return $row;
        }

        $slug = self::routeToSlug($page->route);
        $row['conflicts'] = $this->conflictsFor($page, $slug);
        if ($row['conflicts'] !== []) {
            $row['action'] = 'conflict';

            return $row;
        }

        $this->fillConversion($page, $row);

        return $row;
    }

    /** @return array<string, mixed> */
    private function migrateOne(Page $page): array
    {
        $row = $this->baseRow($page);

        $existing = self::fetchSectionPageByLegacyId($page->id);
        if ($existing !== null) {
            $row['section_page_id'] = $existing->id;
            $row['status'] = $existing->migrationState;

            // idempotency: cutover done — leave alone; do not undo operator
            // rollback with a second write
            $action = match ($existing->migrationState) {
                SectionPage::MIGRATION_CUTOVER => 'already',
                SectionPage::MIGRATION_ROLLED_BACK => 'rolled_back_skip',
                default => 'resumed',
            };
            $row['action'] = $action;

            if ($action !== 'resumed') {
                return $row;
            }

            // converted without cutover — previous run aborted: finish it
            return $this->finishCutover($existing, $page, $row);
        }

        $slug = self::routeToSlug($page->route);
        $row['conflicts'] = $this->conflictsFor($page, $slug);
        if ($row['conflicts'] !== []) {
            $row['action'] = 'conflict';

            return $row; // conflicts → report without write or cutover
        }

        $doc = $this->buildDocument($page, $row);
        $row['slug'] = $doc['meta']['slug'];

        // create → migration columns (legacy_page_id already set — assertSlugUsable
        // sees own-legacy-route exemption) → saveDraft, as one unit: a document the
        // normalizer refuses must not leave a `converted` row that every later run resumes
        $title = transValue($page->title, LocaleText::defaultLocale());
        $id = db()->transaction(function () use ($page, $doc, $title, $slug): int {
            $sp = $this->pages->create($title !== '' ? $title : $slug ?? 'Legacy');
            $this->setMigrationColumns($sp->id, [
                'legacy_page_id' => $page->id,
                'migration_state' => SectionPage::MIGRATION_CONVERTED,
                'visible_only_for_guests' => $page->visibleOnlyForGuests ? 1 : 0,
                'visible_only_for_logged_in' => $page->visibleOnlyForLoggedIn ? 1 : 0,
                'permissions' => $this->pagePermissionNames($page),
            ]);
            $this->pages->saveDraft($sp->id, $doc, 0);

            return $sp->id;
        });

        $fresh = self::fetchSectionPageById((int) $id);
        if ($fresh === null) {
            throw new \LogicException('section page vanished after create'); // unreachable: just wrote it
        }

        return $this->finishCutover($fresh, $page, $row);
    }

    /**
     * publish → parity-check → cutover + invalidate both systems' route-map/caches.
     * Operation-level atomicity: any failure leaves the page in converted
     * (legacy route active); a later write finishes it (resumed).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function finishCutover(SectionPage $sp, Page $page, array $row): array
    {
        $row['section_page_id'] = $sp->id;
        $this->fillConversion($page, $row);

        if ($sp->published === null) {
            $this->pages->publish($sp->id, $sp->revision);
        }

        // parity-check: published snapshot present, slug denormalization and
        // slug-map agree — only then enable section route
        $fresh = self::fetchSectionPageById($sp->id);
        $expectedSlug = self::routeToSlug($page->route);
        $parity =
            $fresh !== null
            && $fresh->published !== null
            && $fresh->slug === $expectedSlug
            && $expectedSlug !== null
            && $this->slugMap->resolve($expectedSlug) === $sp->id;
        if (!$parity) {
            $row['action'] = 'parity_failed';
            $row['status'] = SectionPage::MIGRATION_CONVERTED;
            $conflicts = is_array($row['conflicts']) ? $row['conflicts'] : [];
            $row['conflicts'] = [...$conflicts, 'parity_failed'];

            return $row; // legacy route NOT disabled
        }

        $this->setMigrationColumns($sp->id, ['migration_state' => SectionPage::MIGRATION_CUTOVER]);
        $this->invalidateRouteCaches($page->route);

        $row['action'] = 'converted';
        $row['status'] = SectionPage::MIGRATION_CUTOVER;

        return $row;
    }

    /**
     * Slug/route conflicts: system reserve always conflicts; router
     * reserve — conflict if the taken path is NOT this page's own legacy route
     * (disabled at cutover); slug taken by another SectionPage — conflict.
     *
     * @return list<string>
     */
    private function conflictsFor(Page $page, ?string $slug): array
    {
        if ($slug === null) {
            return [self::CONFLICT_UNCONVERTIBLE_ROUTE];
        }

        $conflicts = [];
        if ($this->isModuleRoute($page->route)) {
            $conflicts[] = self::CONFLICT_MODULE_ROUTE;
        }
        if ($this->reserved->isListed($slug)) {
            $conflicts[] = self::CONFLICT_SLUG_RESERVED;
        } elseif ('/' . $slug !== $page->route && $this->reserved->isReserved($slug)) {
            $conflicts[] = self::CONFLICT_SLUG_RESERVED;
        }

        // @mago-expect analysis:missing-magic-method — Cycle ActiveRecord::query()
        $owner = SectionPage::query()->where('slug', $slug)->fetchOne(); // @mago-expect analysis:mixed-assignment — Cycle fetchOne returns mixed
        if ($owner instanceof SectionPage && $owner->legacyPageId !== $page->id) {
            $conflicts[] = self::CONFLICT_SLUG_TAKEN;
        }

        return $conflicts;
    }

    /**
     * A legacy page on a route a controller already serves only framed that controller's output
     * (its `Content` block): a section page there would cover the module's own page.
     */
    private function isModuleRoute(string $route): bool
    {
        $path = '/' . trim($route, '/');
        // The engine's own home route serves whatever page is adopted as home: not a module page.
        if ($path === '/') {
            return false;
        }
        foreach ($this->router->getRoutes() as $candidate) {
            $methods = $candidate->getMethods();
            if ($candidate->getPath() !== $path || $methods !== [] && !in_array('GET', $methods, true)) {
                continue;
            }
            $controller = $candidate->getDefault('_controller'); // @mago-expect analysis:mixed-assignment — route defaults are mixed
            if (!is_array($controller) || ( $controller[0] ?? null ) !== PageController::class) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, mixed> */
    private function baseRow(Page $page): array
    {
        return [
            'legacy_id' => $page->id,
            'route' => $page->route,
            'slug' => self::routeToSlug($page->route),
            'action' => 'pending',
            'status' => null,
            'section_page_id' => null,
            'sections' => 0,
            'conflicts' => [],
            'skipped_widgets' => [],
            'missing_widgets' => [],
        ];
    }
}
