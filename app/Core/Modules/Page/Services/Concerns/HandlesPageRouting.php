<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Page\Services\Concerns;

use Flute\Core\Database\Entities\Page;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Page\Controllers\PageController;
use Throwable;

trait HandlesPageRouting
{
    protected function loadAllPages(): void
    {
        if (self::$pagesLoaded) {
            return;
        }

        if (is_admin_path()) {
            return;
        }

        try {
            $pageRoutes = cache()->callback(
                self::PAGES_CACHE_KEY,
                static function () {
                    $pages = Page::query()->load('permissions')->fetchAll();

                    // Pages replaced by a SectionPage stay out of the route map; a published home takes "/".
                    $cutover = SectionPage::cutoverLegacyPageIds();
                    $homeAdopted = SectionPage::hasPublishedHome();

                    if ($cutover !== [] || $homeAdopted) {
                        $pages = array_values(array_filter(
                            $pages,
                            static fn($page) => (
                                !in_array($page->id, $cutover, true) && !( $homeAdopted && $page->route === '/' )
                            ),
                        ));
                    }

                    return self::mapPagesToRoutes($pages);
                },
                is_performance() ? self::PAGES_CACHE_TIME : 30,
            );
        } catch (Throwable $e) {
            $pageRoutes = $this->useCachedPageRoutes($e, 'page route lookup');
        }

        $this->registerPageRoutesFromCache($pageRoutes);

        self::$pagesLoaded = true;
    }

    protected function registerPageRoutesFromCache(array $pageRoutes): void
    {
        foreach ($pageRoutes as $pageData) {
            $route = $pageData['route'] ?? null;
            $permissions = array_filter($pageData['permissions'] ?? []);

            if (!$route) {
                continue;
            }

            if ($this->router->hasRoute($route, 'GET')) {
                continue;
            }

            $this->router->get($route, [PageController::class, 'index'])->middleware(
                'page.permissions:' . implode(',', $permissions),
            );
        }
    }

    protected function registerSinglePageRoute(Page $page): void
    {
        if (!$page->route) {
            return;
        }

        // A page replaced by a SectionPage gets no route.
        if (in_array($page->id, SectionPage::cutoverLegacyPageIds(), true)) {
            return;
        }

        if ($page->route === '/' && SectionPage::hasPublishedHome()) {
            return;
        }

        if ($this->router->hasRoute($page->route, 'GET')) {
            return;
        }

        $permissions = self::permissionNames($page);

        $this->router->get($page->route, [PageController::class, 'index'])->middleware(
            'page.permissions:' . implode(',', $permissions),
        );
    }

    /**
     * @param list<Page> $pages
     * @return list<array{id: int, route: string, permissions: list<string>}>
     */
    protected static function mapPagesToRoutes(array $pages): array
    {
        return array_map(static fn(Page $page): array => [
            'id' => $page->id,
            'route' => $page->route,
            'permissions' => self::permissionNames($page),
        ], $pages);
    }

    /**
     * @return list<string>
     */
    protected static function permissionNames(Page $page): array
    {
        return array_values(array_map(
            static fn(Permission $permission): string => $permission->name,
            $page->getPermissions(),
        ));
    }

    protected function useCachedPageRoutes(Throwable $e, string $context): array
    {
        $this->handlePagesDatabaseFailure($e, $context);

        try {
            $cachedRoutes = cache()->get(self::PAGES_CACHE_KEY, []);
        } catch (Throwable) {
            $cachedRoutes = [];
        }

        return is_array($cachedRoutes) ? $cachedRoutes : [];
    }

    protected function handlePagesDatabaseFailure(Throwable $e, string $context): void
    {
        $this->pagesDatabaseUnavailable = true;

        if ($this->pagesDatabaseFailureLogged) {
            return;
        }

        $this->logger->warning("Page database {$context} failed, using degraded page state: " . $e->getMessage());
        $this->pagesDatabaseFailureLogged = true;
    }
}
