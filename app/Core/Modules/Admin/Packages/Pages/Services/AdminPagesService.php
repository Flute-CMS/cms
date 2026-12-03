<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Services;

use Flute\Core\Database\Entities\Page;
use Flute\Core\Database\Entities\PageBlock;
use Flute\Core\Database\Entities\PagePermission;
use Flute\Core\Enums\BootContext;
use Flute\Core\Kernel\PageCacheStore;
use Flute\Core\Modules\Sections\Services\ReservedSlugRegistry;
use Flute\Core\Modules\Studio\Checks\SitePaths;
use Flute\Core\Router\Contracts\RouterInterface;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Throwable;

class AdminPagesService
{
    public function __construct(
        private readonly ?ReservedSlugRegistry $reserved = null,
        private readonly ?RouterInterface $router = null,
    ) {
    }

    public function savePage(?Page $page, array $data): Page
    {
        $previousRoute = $page->route ?? null;

        if (!$page) {
            $page = new Page();
        }

        $page->route = $data['route'];
        $page->title = $data['title'];
        $page->description = $data['description'] ?? null;
        $page->keywords = $data['keywords'] ?? null;
        $page->robots = $data['robots'] ?? null;
        $page->og_image = $data['og_image'] ?? null;

        $page->save();

        $this->invalidatePageCaches($previousRoute, $page->route);

        return $page;
    }

    public function deletePage(Page $page): void
    {
        $route = $page->route ?? null;
        $entities = [
            ...PageBlock::findAll(['page_id' => $page->id]),
            ...PagePermission::findAll(['page_id' => $page->id]),
            $page,
        ];

        transaction($entities, 'delete')->run();

        $this->invalidatePageCaches($route);
    }

    public function deletePageBlock(PageBlock $block): void
    {
        $block->delete();
    }

    /** One leading slash and no repeated ones: `//admin` is the address `/admin`. Empty stays empty. */
    public static function normalizeRoute(string $typed): string
    {
        $route = trim($typed);

        return $route === '' ? '' : '/' . ltrim((string) preg_replace('#/{2,}#', '/', $route), '/');
    }

    /**
     * An address a page can never serve: the admin and API trees, and a reserved slug no route answers on.
     * A page on an address that already has a route is allowed: it gives that route its title, SEO and blocks.
     */
    public function isSystemRoute(string $route): bool
    {
        $route = self::normalizeRoute($route);
        if (BootContext::fromPath($route) !== BootContext::Front) {
            return true;
        }

        $first = explode('/', trim($route, '/'))[0];

        return (
            $first !== ''
            && ( $this->reserved ?? app(ReservedSlugRegistry::class) )->isListed($first)
            && !$this->routed($route)
        );
    }

    /**
     * A GET route of its own answers there; the `/{slug}` section fallback answers everywhere and does not count.
     *
     * @mago-ignore analysis:non-existent-class-like,non-existent-class,impossible-assignment,mixed-assignment — Symfony Routing sits outside the analysed sources
     */
    public function routed(string $route): bool
    {
        /** @var RouterInterface $router */
        $router = $this->router ?? app(RouterInterface::class);

        try {
            $match = ( new UrlMatcher($router->getRoutes(), new RequestContext('', 'GET')) )->match(
                '/' . trim($route, '/'),
            );
        } catch (Throwable) {
            return false;
        }

        return ( $match['_route'] ?? '' ) !== SitePaths::FALLBACK;
    }

    public function invalidatePageCaches(?string ...$routes): void
    {
        if (function_exists('cache')) {
            try {
                cache()->deleteImmediately('flute.pages.all');
            } catch (Throwable $e) {
                logs()->warning($e);
            }

            foreach (array_filter(array_unique($routes)) as $route) {
                try {
                    cache()->deleteImmediately('flute.page.route.' . md5($route));
                } catch (Throwable $e) {
                    logs()->warning($e);
                }
            }
        }

        try {
            PageCacheStore::flush();
        } catch (Throwable $e) {
            logs()->warning($e);
        }

        if (function_exists('cache_bump_epoch')) {
            cache_bump_epoch();
        }

        if (function_exists('cache_warmup_mark')) {
            cache_warmup_mark();
        }
    }
}
