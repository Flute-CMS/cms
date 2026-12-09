<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Queries;

use Flute\Admin\Packages\Pages\Pages\PageListPage;
use Flute\Admin\Packages\Pages\Services\AdminPagesService;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\Page;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Services\ReservedSlugRegistry;

/**
 * Read model for the pages list: the pages of the site and the title-and-SEO records of other addresses in one table.
 */
final class PageListQuery
{
    public const SITE_PREFIX = 's';

    private const SORT = ['title' => 'title', 'updatedAt' => 'updated'];

    /** The id of a page of the site as the table carries it, or null for a title-and-SEO record. */
    public static function siteId(mixed $rowId): ?int
    {
        return is_string($rowId) && preg_match('/^' . self::SITE_PREFIX . '([1-9][0-9]*)$/', $rowId, $m) === 1
            ? (int) $m[1]
            : null;
    }

    /**
     * ponytail: both tables are read whole and sorted here; move the sort into SQL when a site holds thousands of pages.
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function paginate(TableState $state): array
    {
        $rows = [...$this->sitePages(), ...$this->records()];

        $q = mb_strtolower(trim($state->search()));
        if ($q !== '') {
            $rows = array_filter($rows, static fn(array $row): bool => str_contains(
                mb_strtolower($row['title'] . ' ' . $row['route']),
                $q,
            ));
        }

        $field = self::SORT[$state->sort() ?? ''] ?? null;
        $sign = $field !== null && $state->direction() === 'asc' ? 1 : -1;
        usort(
            $rows,
            static fn(array $a, array $b): int => (
                $sign
                * ( $field === 'title' ? strnatcasecmp($a['title'], $b['title']) : $a['updated'] <=> $b['updated'] )
            ),
        );

        return [
            'rows' => array_slice($rows, $state->offset(), $state->perPage()),
            'total' => count($rows),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function sitePages(): array
    {
        $rows = [];
        foreach (SectionPage::query()->fetchAll() as $page) {
            if (!$page instanceof SectionPage) {
                continue;
            }

            $slug = $page->slug ?? $page->draft['meta']['slug'] ?? null;
            $slug = is_string($slug) && $slug !== '' ? $slug : null;
            $home = $slug === ReservedSlugRegistry::HOME;
            $route = match (true) {
                $slug === null => '',
                $home => '/',
                default => '/' . $slug,
            };
            $updated = $page->updatedAt ?? $page->createdAt;
            $studio = $route === '' ? '' : PageListPage::studioUrl($route);

            $rows[] = [
                'id' => self::SITE_PREFIX . $page->id,
                'title' => $page->displayName(),
                'route' => $route,
                'site' => true,
                'home' => $home,
                'published' => $page->published !== null,
                'visibleOnlyForLoggedIn' => $page->visibleOnlyForLoggedIn,
                'visibleOnlyForGuests' => $page->visibleOnlyForGuests,
                'updated' => $updated->getTimestamp(),
                'updatedAt' => $updated->format('d.m.Y H:i'),
                '_href' => $studio,
            ];
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function records(): array
    {
        $moved = SectionPage::cutoverLegacyPageIds();
        $service = app(AdminPagesService::class);
        $rows = [];
        foreach (Page::query()->fetchAll() as $page) {
            if (!$page instanceof Page || in_array($page->id, $moved, true)) {
                continue;
            }

            $updated = $page->updatedAt ?? $page->createdAt ?? null;

            $rows[] = [
                'id' => $page->id,
                'title' => (string) transValue($page->title),
                'route' => (string) $page->route,
                'site' => false,
                'home' => false,
                'published' => true,
                'section' => $service->routed((string) $page->route),
                'visibleOnlyForLoggedIn' => $page->visibleOnlyForLoggedIn,
                'visibleOnlyForGuests' => $page->visibleOnlyForGuests,
                'updated' => $updated?->getTimestamp() ?? 0,
                'updatedAt' => $updated?->format('d.m.Y H:i') ?? '',
                '_href' => PageListPage::studioUrl((string) $page->route),
            ];
        }

        return $rows;
    }
}
