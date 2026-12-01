<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Concerns;

use Flute\Core\Router\SectionAddress;
use Symfony\Component\Routing\RouteCollection;

/**
 * A route written as `/{@example.slug:example}/cart` lives under the first segment the site owner chose:
 * the config key before the colon, the address used until it is set after it.
 */
trait HandlesSectionAddresses
{
    /**
     * @var array<string, array{default: string, slug: string}> by config key: the segment the routes were built with
     */
    private array $sections = [];

    /** @return array<string, string> config key => the first segment its routes answer at now */
    public function sectionAddresses(): array
    {
        return array_map(static fn(array $section): string => $section['slug'], $this->sections);
    }

    protected function resolveSectionUri(string $uri): string
    {
        if (!str_contains($uri, '{@')) {
            return $uri;
        }

        return (string) preg_replace_callback(
            SectionAddress::PLACEHOLDER,
            fn(array $match): string => $this->sectionSlug($match[1], $match[2]),
            $uri,
        );
    }

    /** One answer per key for the whole table: a value changed mid-request moves every route at once. */
    protected function sectionSlug(string $key, string $default): string
    {
        return ( $this->sections[$key] ??= [
            'default' => $default,
            'slug' => SectionAddress::clean(config($key)) ?? $default,
        ] )['slug'];
    }

    /**
     * The routes were registered with the addresses of that moment — once per process in a resident
     * worker. When an address was changed since, they move in place: in the live tables and in the
     * copy every request of the worker starts from.
     */
    public function followSectionAddresses(): void
    {
        $moved = [];
        foreach ($this->sections as $key => $section) {
            $now = SectionAddress::clean(config($key)) ?? $section['default'];
            if ($now !== $section['slug']) {
                $moved['/' . $section['slug']] = '/' . $now;
                $this->sections[$key]['slug'] = $now;
            }
        }

        if ($moved === []) {
            return;
        }

        $this->materializeRoutes();

        $tables = [
            $this->routes,
            $this->compilableRoutes,
            $this->dynamicRoutes,
            $this->frontCompilableRoutes,
            $this->adminCompilableRoutes,
            $this->frontDynamicRoutes,
            $this->adminDynamicRoutes,
            ...array_values($this->bootRoutes['tables'] ?? []),
        ];

        foreach ($tables as $table) {
            /** @var RouteCollection $table */
            foreach ($table as $route) {
                $template = $route->getOption(SectionAddress::OPTION);
                if (is_string($template)) {
                    $route->setPath($this->resolveSectionUri($template));
                }
            }
        }

        $this->registeredDynamicRoutes = self::movePaths($this->registeredDynamicRoutes, $moved);
        if ($this->bootRoutes !== null) {
            $this->bootRoutes['dynamic'] = self::movePaths($this->bootRoutes['dynamic'], $moved);
        }

        $this->routePathIndex = null;
        $this->urlGenerator = null;
    }

    /**
     * @param array<string, array<int, string>> $paths
     * @param array<string, string> $moved old first segment => new one, both with the leading slash
     * @return array<string, array<int, string>>
     */
    private static function movePaths(array $paths, array $moved): array
    {
        $out = [];
        foreach ($paths as $path => $methods) {
            foreach ($moved as $from => $to) {
                if ($path === $from || str_starts_with($path, $from . '/')) {
                    $path = $to . substr($path, strlen($from));

                    break;
                }
            }
            $out[$path] = $methods;
        }

        return $out;
    }
}
