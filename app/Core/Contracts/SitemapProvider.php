<?php

declare(strict_types = 1);

namespace Flute\Core\Contracts;

/**
 * Contract for modules that contribute URLs to the core sitemap.
 *
 * Each entry is an array with `loc` (absolute or root-relative path); lastmod, changefreq and priority are optional.
 *
 * Yield entries rather than building an array, so large datasets do not exhaust memory.
 */
interface SitemapProvider
{
    /**
     * @return iterable<array{loc: string, lastmod?: string, changefreq?: string, priority?: float|string}>
     */
    public function urls(): iterable;
}
