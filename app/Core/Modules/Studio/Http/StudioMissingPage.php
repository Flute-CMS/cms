<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Http;

use Flute\Core\Modules\Sections\Services\ReservedSlugRegistry;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Modules\Studio\Content\EditTarget;
use Flute\Core\Modules\Studio\Content\PageMeta;
use Symfony\Component\HttpFoundation\Response;

/**
 * A 404 at an address nobody owns: no page, no draft, no route but the pages' own fallback. An editor may open
 * Studio there to create the page; a module's missing record and every other 404 stay the site's own.
 */
final class StudioMissingPage
{
    public const ROUTE = 'sections.fallback';

    private const HOME_ROUTE = 'home';

    /** Request attribute: the theme drew its "nothing here yet" card instead of content. */
    private const EMPTY = 'studio.empty_page';

    /** The address of this 404 an editor can create a page at, or null. */
    public static function of(Response $response): ?string
    {
        return $response->getStatusCode() === 404 ? self::here() : null;
    }

    public static function markEmpty(): void
    {
        request()->attributes->set(self::EMPTY, true);
    }

    /** Same rule without the response, for the 404 view itself. A front page with nothing on it counts too. */
    public static function here(): ?string
    {
        if (!EditTarget::allowed()) {
            return null;
        }

        /** @var SlugMap $slugs */
        $slugs = app(SlugMap::class);
        /** @var ReservedSlugRegistry $reserved */
        $reserved = app(ReservedSlugRegistry::class);

        $path = request()->getPathInfo() ?: '/';
        $route = router()->getCurrentRoute()?->getName();

        if ($path === '/' && $route === self::HOME_ROUTE) {
            $home = ReservedSlugRegistry::HOME;
            $isEmpty = request()->attributes->getBoolean(self::EMPTY);

            return $isEmpty && $slugs->resolve($home) === null && $slugs->draftOnly($home) === null ? $home : null;
        }

        return self::free(
            $path,
            $route,
            static fn(string $slug): bool => (
                $reserved->isReserved($slug)
                || $slugs->resolve($slug) !== null
                || $slugs->draftOnly($slug) !== null
            ),
        );
    }

    /** @param \Closure(string): bool $taken */
    public static function free(string $path, ?string $route, \Closure $taken): ?string
    {
        $slug = substr($path, 1);

        if (
            $route !== self::ROUTE
            || !str_starts_with($path, '/')
            || StudioInjector::skipped($path)
            || preg_match(PageMeta::SLUG, $slug) !== 1
        ) {
            return null;
        }

        return $taken($slug) ? null : $slug;
    }
}
