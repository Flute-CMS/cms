<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Icons\Controllers;

use Flute\Core\Modules\Icons\Services\IconFinder;
use Flute\Core\Modules\Icons\Services\SvgShape;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

// Studio editors pick icons too (the shared picker, ui::partials.icon-picker) — same set as the media library.
#[Route('admin/api/icons', middleware: ['can.any:admin,sections.edit,sections.theme'])]
class IconController extends BaseController
{
    protected IconFinder $iconFinder;

    public function __construct(
        IconFinder $iconFinder,
    ) {
        $this->iconFinder = $iconFinder;
    }

    /**
     * @Get("packages")
     */
    #[Get('packages')]
    public function getPackages(): JsonResponse
    {
        $packages = $this->iconFinder->getPackages();

        $result = [];
        foreach ($packages as $prefix) {
            $category = $this->getCategoryForPrefix($prefix);
            $categories = $this->iconFinder->getCategoriesInPackage($prefix);

            $result[] = [
                'prefix' => $prefix,
                'name' => $category,
                'category' => $category,
                'categories' => $categories,
            ];
        }

        usort($result, static fn($a, $b) => strcmp($a['category'], $b['category']));

        return $this->jsonCached($result, 86400);
    }

    #[Get('packages/{prefix}')]
    public function getIcons(string $prefix, FluteRequest $request): JsonResponse
    {
        $categoryName = is_string($request->input('category')) ? $request->input('category') : null;
        $icons = $this->iconFinder->getIconsInPackage($prefix, $categoryName);
        $category = $this->getCategoryForPrefix($prefix);
        $categories = $this->iconFinder->getCategoriesInPackage($prefix);

        $limit = 100;
        $total = count($icons);
        $icons = array_slice($icons, 0, $limit);

        return $this->json([
            'prefix' => $prefix,
            'name' => $category,
            'category' => $category,
            'categories' => $categories,
            'currentCategory' => $categoryName,
            'icons' => $icons,
            'total' => $total,
            'limited' => $total > $limit,
        ]);
    }

    #[Get('packages/{prefix}/categories')]
    public function getCategories(string $prefix): JsonResponse
    {
        $categories = $this->iconFinder->getCategoriesInPackage($prefix);
        $packageCategory = $this->getCategoryForPrefix($prefix);

        return $this->json([
            'prefix' => $prefix,
            'name' => $packageCategory,
            'category' => $packageCategory,
            'categories' => $categories,
        ]);
    }

    // The site's <x-icon-field> opens the picker for any signed-in writer: these two read the public icon sets.
    #[Get('all', middleware: ['auth'], withoutMiddleware: ['can.any'])]
    public function getAllIcons(): JsonResponse
    {
        $packages = $this->iconFinder->getPackages();

        $result = [];
        foreach ($packages as $prefix) {
            $icons = $this->iconFinder->getIconsInPackage($prefix);
            $category = $this->getCategoryForPrefix($prefix);
            $categories = $this->iconFinder->getCategoriesInPackage($prefix);

            $result[] = [
                'prefix' => $prefix,
                'name' => $category,
                'category' => $category,
                'categories' => $categories,
                'icons' => $icons,
                'wordmarks' => $this->wordmarks((string) $prefix, $icons),
            ];
        }

        // The picker's search index: names only, fetched once per page, reused by the browser.
        return $this->jsonCached($result, 3600);
    }

    /**
     * @Get("render")
     */
    #[Get('render')]
    public function renderIcon(FluteRequest $request): Response
    {
        $path = $request->input('path');

        if (!$path) {
            return $this->json(['error' => 'Path parameter is required'], 400);
        }

        $svg = $this->iconFinder->loadFile($path);
        if (!$svg) {
            return $this->json(['error' => 'Icon not found'], 404);
        }

        return new Response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @Get("search")
     */
    #[Get('search')]
    public function searchIcons(FluteRequest $request): JsonResponse
    {
        $query = $request->input('q');
        $prefix = $request->input('prefix');
        $category = $request->input('category');

        if (empty($query) || strlen($query) < 2) {
            return $this->json(['error' => 'Search query is too short'], 400);
        }

        // No prefix = combined search across every installed package (and all
        // of their styles); category only narrows within an explicit package.
        $prefixes = $prefix ? [$prefix] : $this->iconFinder->getPackages();
        $category = $prefix ? $category : null;

        $cacheKey = 'icons.search.' . md5(implode(',', $prefixes) . ".{$category}.{$query}");

        $result = cache()->callback(
            $cacheKey,
            function () use ($prefixes, $prefix, $category, $query) {
                $query = strtolower($query);

                $matchingPaths = [];
                foreach ($prefixes as $packagePrefix) {
                    foreach ($this->iconFinder->getIconsInPackage($packagePrefix, $category) as $icon) {
                        $iconName = strtolower(str_replace('-', ' ', $icon));
                        if (str_contains($iconName, $query)) {
                            $matchingPaths[] = "{$packagePrefix}.{$icon}";
                        }
                    }
                }

                $paths = array_slice($matchingPaths, 0, 300);

                $icons = [];
                foreach ($paths as $path) {
                    $svg = $this->iconFinder->loadFile($path);
                    if ($svg) {
                        $icons[] = [
                            'path' => $path,
                            'svg' => $svg,
                            'displayName' => $this->getDisplayNameFromPath($path),
                        ];
                    }
                }

                return [
                    'prefix' => $prefix,
                    'query' => $query,
                    'category' => $category,
                    'total' => count($matchingPaths),
                    'icons' => $icons,
                ];
            },
            3600,
        );

        return $this->jsonCached($result);
    }

    /**
     * @Get("batch-render")
     */
    #[Get('batch-render', middleware: ['auth'], withoutMiddleware: ['can.any'])]
    public function batchRenderIcons(FluteRequest $request): JsonResponse
    {
        $paths = $request->input('paths', []);
        $prefix = $request->input('prefix');
        $category = $request->input('category');
        $limit = min((int) $request->input('limit', 150), 300);
        $page = max((int) $request->input('page', 1), 1);

        if (!$prefix && empty($paths)) {
            return $this->json([
                'error' => 'Paths parameter is required when prefix is not specified',
            ], 400);
        }

        if ($prefix) {
            $cacheKey = "icons.batch.{$prefix}.{$category}.{$limit}.{$page}";

            $result = cache()->callback(
                $cacheKey,
                function () use ($prefix, $category, $limit, $page) {
                    $icons = $this->iconFinder->getIconsInPackage($prefix, $category);
                    $total = count($icons);
                    $icons = array_slice($icons, ( $page - 1 ) * $limit, $limit);
                    $paths = array_map(static fn($icon) => "{$prefix}.{$icon}", $icons);

                    $rendered = [];
                    foreach ($paths as $path) {
                        $svg = $this->iconFinder->loadFile($path);
                        if ($svg) {
                            $rendered[] = [
                                'path' => $path,
                                'svg' => $svg,
                                'displayName' => $this->getDisplayNameFromPath($path),
                            ];
                        }
                    }

                    return [
                        'prefix' => $prefix,
                        'category' => $category,
                        'page' => $page,
                        'limit' => $limit,
                        'total' => $total,
                        'totalPages' => (int) ceil($total / $limit),
                        'icons' => $rendered,
                    ];
                },
                86400,
            );

            return $this->jsonCached($result, 86400);
        }

        $paths = array_slice($paths, 0, 300);
        $result = ['icons' => []];

        foreach ($paths as $path) {
            $svg = $this->iconFinder->loadFile($path);
            if ($svg) {
                $result['icons'][] = [
                    'path' => $path,
                    'svg' => $svg,
                    'displayName' => $this->getDisplayNameFromPath($path),
                ];
            }
        }

        return $this->jsonCached($result);
    }

    /**
     * Icons that are spelled-out logos (unreadable in a square cell): the picker leaves them out.
     * One pass over the pack's SVGs, cached for a day.
     *
     * @param array<mixed> $icons
     * @return list<string>
     */
    private function wordmarks(string $prefix, array $icons): array
    {
        $scan = function () use ($prefix, $icons): array {
            $out = [];
            foreach ($icons as $icon) {
                $svg = $this->iconFinder->loadFile($prefix . '.' . (string) $icon);
                if ($svg !== null && SvgShape::isWordmark($svg)) {
                    $out[] = (string) $icon;
                }
            }

            return $out;
        };
        /** @var \Flute\Core\Cache\AbstractCacheDriver $cache */
        $cache = cache();
        /** @var mixed $list */
        $list = $cache->callback('icons.wordmarks.' . $prefix, $scan, 86400);

        return is_array($list) ? array_values(array_map(strval(...), $list)) : [];
    }

    protected function getCategoryForPrefix(string $prefix): string
    {
        return match (ltrim(strtolower($prefix), '@')) {
            'ph' => 'Phosphor Icons',
            'fa' => 'Font Awesome',
            'si' => 'Simple Icons',
            'lu' => 'Lucide',
            'tb' => 'Tabler Icons',
            'sl' => 'Solar',
            default => ucfirst($prefix),
        };
    }

    protected function getDisplayNameFromPath(string $path): string
    {
        $parts = explode('.', $path);
        $prefix = $parts[0] ?? '';

        if ($prefix === 'ph') {
            $style = $parts[1] ?? '';
            $name = $parts[2] ?? '';

            if ($style === 'bold' && str_ends_with($name, '-bold')) {
                $name = substr($name, 0, -5);
            }

            return ucfirst(str_replace('-', ' ', $name));
        }

        if ($prefix === 'fa' || $prefix === 'tb' || $prefix === 'sl') {
            $name = $parts[2] ?? $parts[1] ?? '';

            return ucfirst(str_replace('-', ' ', $name));
        }

        return ucfirst(str_replace('-', ' ', end($parts)));
    }

    protected function jsonCached(array $data, int $maxAge = 3600): JsonResponse
    {
        $response = $this->json($data);
        $response->headers->set('Cache-Control', "public, max-age={$maxAge}");

        return $response;
    }
}
