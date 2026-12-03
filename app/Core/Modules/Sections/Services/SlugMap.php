<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Services;

use Flute\Core\Database\Entities\SectionPage;

/**
 * Cached map of published slugs for the fallback resolver:
 * TTL 300s + explicit invalidation on publish/unpublish/delete/slug change.
 */
final class SlugMap
{
    public const CACHE_KEY = 'sections.slug_map';
    public const TTL = 300;

    public function resolve(string $slug): ?int
    {
        return $this->map()[$slug] ?? null;
    }

    /** @return array<string, int> slug => page id */
    public function map(): array
    {
        return cache()->callback(
            self::CACHE_KEY,
            static function (): array {
                $map = [];
                // Two columns, not the documents: each row carries its draft and published JSON.
                $rows = db()
                    ->select('id', 'slug')
                    ->from('section_pages')
                    ->where('slug', '!=', null)
                    ->where('published_at', '!=', null)
                    ->where('published', '!=', null)
                    ->fetchAll();
                foreach ($rows as $row) {
                    $map[(string) $row['slug']] = (int) $row['id'];
                }

                return $map;
            },
            self::TTL,
        );
    }

    /**
     * A page by the address typed into its draft that it is not live at yet: never published, or moved — for an
     * editor in Studio only (a new or moved page must be editable before the publish that takes it there).
     * Uncached: editors only, pages are tens at most.
     *
     * @mago-ignore analysis:missing-magic-method,mixed-assignment — Cycle ActiveRecord::query() and fetchAll() are untyped
     */
    public function draftOnly(string $slug): ?int
    {
        if (isset($this->map()[$slug])) {
            return null;
        }

        foreach (SectionPage::query()->fetchAll() as $page) {
            if (
                $page instanceof SectionPage
                && ( $page->draft['meta']['slug'] ?? null ) === $slug
                && ( $page->published === null || $page->slug !== $slug )
            ) {
                return $page->id;
            }
        }

        return null;
    }

    public function invalidate(): void
    {
        cache()->delete(self::CACHE_KEY);
    }
}
