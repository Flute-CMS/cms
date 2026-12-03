<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Services;

use Flute\Core\Contracts\SitemapProvider;
use Flute\Core\Database\Entities\SectionPage;

/**
 * Published Section pages into the shared sitemap: stream of published
 * slugs; draft/unpublished are excluded. Pages are tens at most — filter in PHP,
 * same as for SlugMap.
 */
final class SectionsSitemapProvider implements SitemapProvider
{
    public function urls(): iterable
    {
        // @mago-expect analysis:missing-magic-method — Cycle ActiveRecord::query()
        foreach (SectionPage::query()->fetchAll() as $page) { // @mago-expect analysis:mixed-assignment — Cycle fetchAll returns mixed
            if (!$page instanceof SectionPage) {
                continue;
            }
            if (
                $page->slug === null
                || $page->publishedAt === null
                || !empty($page->published['meta']['seo']['noindex'])
                || $page->visibleOnlyForLoggedIn
                || array_filter($page->permissions ?? []) !== []
            ) {
                continue;
            }

            yield [
                'loc' => '/' . $page->slug,
                'lastmod' => $page->publishedAt->format('Y-m-d'),
                'changefreq' => 'weekly',
                'priority' => 0.7,
            ];
        }
    }
}
