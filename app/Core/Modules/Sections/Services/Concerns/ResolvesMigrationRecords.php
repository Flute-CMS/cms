<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Services\Concerns;

use Flute\Core\Database\Entities\Page;
use Flute\Core\Database\Entities\PageBlock;
use Flute\Core\Database\Entities\PageBlockPermission;
use Flute\Core\Database\Entities\PagePermission;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Database\Support\LoadedRecords;

trait ResolvesMigrationRecords
{
    /** @return list<Page> */
    private function legacyPages(?int $onlyLegacyId): array
    {
        $query = Page::query()->load('permissions')->load('blocks')->load('blocks.permissions');
        if ($onlyLegacyId !== null) {
            $query = $query->where('id', $onlyLegacyId);
        }

        $pages = [];
        // @mago-expect analysis:mixed-assignment — Cycle fetchAll returns mixed
        foreach ($query->fetchAll() as $page) {
            if ($page instanceof Page) {
                $pages[] = $page;
            }
        }

        return $pages;
    }

    /**
     * Migration columns are written outside Studio's CAS flow (converter only);
     * revision is untouched, but the heap is cleaned as on every CAS write.
     */
    private function setMigrationColumns(int $sectionPageId, array $values): void
    {
        if (array_key_exists('permissions', $values) && is_array($values['permissions'])) {
            $values['permissions'] = json_encode(
                $values['permissions'],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            );
        }

        // @mago-expect analysis:invalid-method-access — db() helper resolves at runtime (SectionPageService::casWhere idiom)
        // @mago-expect analysis:mixed-method-access — same, other side of the call
        db()->update('section_pages', $values, ['id' => $sectionPageId])->run();
        \Flute\Core\Modules\Sections\Services\PublishedDocuments::forgetPage($sectionPageId);
        self::cleanOrmHeap();
    }

    /** Invalidate both route-map/caches (legacy pages + sections slug map). */
    private function invalidateRouteCaches(?string ...$routes): void
    {
        /** @var \Flute\Core\Cache\AbstractCacheDriver $cache */
        $cache = cache();

        try {
            $cache->deleteImmediately('flute.pages.all');
        } catch (\Throwable $e) {
            logs()->warning($e);
        }

        $cleanRoutes = [];
        foreach ($routes as $route) {
            if (is_string($route) && $route !== '') {
                $cleanRoutes[] = $route;
            }
        }
        foreach (array_unique($cleanRoutes) as $route) {
            try {
                $cache->deleteImmediately('flute.page.route.' . md5($route));
            } catch (\Throwable $e) {
                logs()->warning($e);
            }
        }

        $this->slugMap->invalidate();

        if (function_exists('cache_bump_epoch')) {
            cache_bump_epoch();
        }
        if (function_exists('cache_warmup_mark')) {
            cache_warmup_mark();
        }
    }

    private static function fetchSectionPageById(int $id): ?SectionPage
    {
        // @mago-expect analysis:missing-magic-method — Cycle ActiveRecord::query()
        $page = SectionPage::query()->where('id', $id)->fetchOne(); // @mago-expect analysis:mixed-assignment — Cycle fetchOne returns mixed

        return $page instanceof SectionPage ? $page : null;
    }

    private static function fetchSectionPageByLegacyId(int $legacyPageId): ?SectionPage
    {
        // @mago-expect analysis:missing-magic-method — Cycle ActiveRecord::query()
        $page = SectionPage::query()->where('legacy_page_id', $legacyPageId)->fetchOne(); // @mago-expect analysis:mixed-assignment — Cycle fetchOne returns mixed

        return $page instanceof SectionPage ? $page : null;
    }

    private static function fetchLegacyRoute(int $legacyPageId): ?string
    {
        $page = Page::query()->where('id', $legacyPageId)->fetchOne(); // @mago-expect analysis:mixed-assignment — Cycle fetchOne returns mixed

        return $page instanceof Page ? $page->route : null;
    }

    private static function cleanOrmHeap(): void
    {
        LoadedRecords::evict(
            Page::class,
            PageBlock::class,
            PagePermission::class,
            PageBlockPermission::class,
            SectionPage::class,
        );
    }
}
