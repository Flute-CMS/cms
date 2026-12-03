<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Content;

use Flute\Core\Database\Entities\Page;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Services\LegacyPageMigrationService;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Router\Contracts\RouterInterface;

final class SiteInventory
{
    public function __construct(
        private readonly SlugMap $slugMap,
        private readonly RouterInterface $router,
    ) {
    }

    public function documents(): array
    {
        $documents = [];

        foreach (SectionPage::query()->fetchAll() as $page) {
            if (!$page instanceof SectionPage) {
                continue;
            }

            $documents[] = [
                'id' => $page->id,
                'name' => $page->name,
                'slug' => $page->slug,
                'draft_slug' => self::slugOfDocument($page->draft),
                'title' => is_string($page->draft['meta']['title'] ?? null) ? $page->draft['meta']['title'] : '',
                'has_published' => $page->published !== null,
                // Publishing copies the draft column, so a page nobody touched since compares equal without normalizing.
                'edited' => $page->published !== null && $page->draft !== $page->published,
                'published_at' => $page->publishedAt?->format('Y-m-d H:i'),
                'legacy_page_id' => $page->legacyPageId,
                'state' => $page->migrationState,
                'revision' => $page->revision,
                'sections' => count($page->published['sections'] ?? $page->draft['sections'] ?? []),
            ];
        }

        return $documents;
    }

    public function legacyPages(): array
    {
        $pages = [];

        foreach (Page::query()->fetchAll() as $page) {
            if (!$page instanceof Page) {
                continue;
            }

            $pages[] = [
                'id' => $page->id,
                'route' => $page->route,
                'title' => transValue($page->title),
                'slug' => LegacyPageMigrationService::routeToSlug($page->route) ?? '',
            ];
        }

        return $pages;
    }

    public function shadowedSlugs(array $documents): array
    {
        $shadowed = [];

        foreach ($documents as $document) {
            $slug = PageAudit::slugOf($document);
            if ($slug === null || $slug === PageAudit::HOME_SLUG || in_array($slug, $shadowed, true)) {
                continue;
            }
            if ($this->router->hasRoute('/' . $slug, 'GET')) {
                $shadowed[] = $slug;
            }
        }

        return $shadowed;
    }

    public function resolved(): array
    {
        return $this->slugMap->map();
    }

    public function legacyPage(string $target): ?Page
    {
        $target = trim($target);

        if ($target !== '' && ctype_digit($target)) {
            $byId = Page::query()
                ->where('id', (int) $target)
                ->fetchOne();
            if ($byId instanceof Page) {
                return $byId;
            }
        }

        $route = '/' . trim($target, '/');
        $byRoute = Page::query()->where('route', $route)->fetchOne();
        if ($byRoute instanceof Page) {
            return $byRoute;
        }

        $slug = LegacyPageMigrationService::routeToSlug($route);
        foreach (Page::query()->fetchAll() as $page) {
            if (
                $page instanceof Page
                && $slug !== null
                && LegacyPageMigrationService::routeToSlug($page->route) === $slug
            ) {
                return $page;
            }
        }

        return null;
    }

    public function document(int $id): ?SectionPage
    {
        $page = SectionPage::query()->where('id', $id)->fetchOne();

        return $page instanceof SectionPage ? $page : null;
    }

    private static function slugOfDocument(array $document): ?string
    {
        $slug = $document['meta']['slug'] ?? null;

        return is_string($slug) && $slug !== '' ? $slug : null;
    }
}
