<?php

declare(strict_types = 1);

namespace Flute\Core\Sitemap;

use Flute\Core\Contracts\SitemapProvider;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/** Root-relative locs are made absolute so the XML stays spec-valid in any request context. */
final class SitemapService
{
    private int $maxUrls;

    private string $defaultChangefreq;

    private float $defaultPriority;

    /** @var list<string> */
    private array $excludePrefixes;

    /** @var list<string> the owner's own, applied to every address, providers' included */
    private array $ownerExclusions;

    /**
     * @param array<string, mixed> $config sitemap config array (config('sitemap'))
     */
    public function __construct(
        private SitemapProviderRegistry $registry,
        private string $baseUrl,
        array $config = [],
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->maxUrls = max(1, (int) ( $config['max_urls'] ?? 50000 ));
        $this->defaultChangefreq = (string) ( $config['defaults']['changefreq'] ?? 'weekly' );
        $this->defaultPriority = (float) ( $config['defaults']['priority'] ?? 0.5 );

        $prefixes = $config['exclude_prefixes'] ?? ['/admin', '/api', '/auth'];
        $this->excludePrefixes = array_values(array_map(
            static fn($p): string => '/' . ltrim((string) $p, '/'),
            is_array($prefixes) ? $prefixes : [],
        ));
        $this->ownerExclusions = array_values(array_map(
            static fn($p): string => rtrim('/' . ltrim(trim((string) $p), '/'), '/'),
            is_array($config['exclude_paths'] ?? null) ? $config['exclude_paths'] : [],
        ));
    }

    /**
     * @param iterable<array{slug: string, lastmod?: ?string}> $builderPages published Builder pages
     */
    public function generate(?RouteCollection $routes = null, iterable $builderPages = []): string
    {
        $entries = $this->collect($routes, $builderPages);

        return $this->renderXml($entries);
    }

    /**
     * @param iterable<array{slug: string, lastmod?: ?string}> $builderPages
     * @return list<array{loc: string, lastmod?: string, changefreq: string, priority: string}>
     */
    public function collect(?RouteCollection $routes = null, iterable $builderPages = []): array
    {
        /** @var array<string, array{loc: string, lastmod?: string, changefreq: string, priority: string}> $byLoc */
        $byLoc = [];

        $add = function (array $raw) use (&$byLoc): bool {
            if (count($byLoc) >= $this->maxUrls) {
                return false;
            }

            $entry = $this->normalize($raw);
            if ($entry === null || $this->isExcludedByOwner($entry['loc'])) {
                return true;
            }

            // First writer wins for a given absolute loc (routes before providers).
            $byLoc[$entry['loc']] ??= $entry;

            return true;
        };

        foreach ($this->routeUrls($routes) as $raw) {
            if (!$add($raw)) {
                return array_values($byLoc);
            }
        }

        foreach ($this->builderPageUrls($builderPages) as $raw) {
            if (!$add($raw)) {
                return array_values($byLoc);
            }
        }

        foreach ($this->providerUrls() as $raw) {
            if (!$add($raw)) {
                return array_values($byLoc);
            }
        }

        return array_values($byLoc);
    }

    /**
     * Public GET routes safe to index: static paths outside the excluded prefixes, not marked `_noindex`.
     *
     * @return iterable<array{loc: string, changefreq?: string, priority?: float}>
     */
    public function routeUrls(?RouteCollection $routes): iterable
    {
        if ($routes === null) {
            return;
        }

        /** @var Route $route */
        foreach ($routes as $route) {
            $methods = $route->getMethods();
            if ($methods !== [] && !in_array('GET', $methods, true)) {
                continue;
            }

            $path = $route->getPath();

            if (
                !$this->isIndexablePath($path)
                || self::isEndpoint($route, $path)
                || $route->getDefault('_noindex') === true
            ) {
                continue;
            }

            yield [
                'loc' => $path,
                'changefreq' => $this->defaultChangefreq,
                'priority' => $path === '/' ? 1.0 : $this->defaultPriority,
            ];
        }
    }

    /**
     * @param iterable<array{slug: string, lastmod?: ?string}> $pages
     * @return iterable<array{loc: string, lastmod?: string, changefreq: string, priority: float}>
     */
    public function builderPageUrls(iterable $pages): iterable
    {
        foreach ($pages as $page) {
            $slug = (string) ( $page['slug'] ?? '' );
            if ($slug === '') {
                continue;
            }

            $loc = '/' . ltrim($slug, '/');
            if (!$this->isIndexablePath($loc)) {
                continue;
            }

            $entry = [
                'loc' => $loc,
                'changefreq' => $this->defaultChangefreq,
                'priority' => 0.7,
            ];

            $lastmod = $page['lastmod'] ?? null;
            if (is_string($lastmod) && $lastmod !== '') {
                $entry['lastmod'] = $lastmod;
            }

            yield $entry;
        }
    }

    /**
     * @return iterable<array{loc: string, lastmod?: string, changefreq?: string, priority?: float|string}>
     */
    public function providerUrls(): iterable
    {
        foreach ($this->registry->all() as $provider) {
            /** @var SitemapProvider $provider */
            // Read lazily inside the try: a generator fails while it is read, and the caller stops reading at max_urls.
            try {
                foreach ($provider->urls() as $url) {
                    if (!is_array($url) || !isset($url['loc'])) {
                        continue;
                    }

                    // Relative provider URLs get the same exclude filter as routes, so a module cannot surface /admin, /api or /auth.
                    $loc = trim((string) $url['loc']);
                    if ($loc !== '' && preg_match('#^https?://#i', $loc) !== 1 && !$this->isIndexablePath($loc)) {
                        continue;
                    }

                    yield $url;
                }
            } catch (\Throwable $e) {
                if (function_exists('logs')) {
                    logs()->warning('Sitemap provider failed: ' . $e->getMessage(), ['provider' => $provider::class]);
                }
            }
        }
    }

    /**
     * @return list<string>
     */
    public function excludePrefixes(): array
    {
        return $this->excludePrefixes;
    }

    private function isExcludedByOwner(string $loc): bool
    {
        if ($this->ownerExclusions === [] || !str_starts_with($loc . '/', $this->baseUrl . '/')) {
            return false;
        }

        $path = rtrim((string) ( parse_url($loc, PHP_URL_PATH) ?: '/' ), '/');
        foreach ($this->ownerExclusions as $prefix) {
            if ($path === $prefix || str_starts_with($path . '/', $prefix . '/')) {
                return true;
            }
        }

        return false;
    }

    private function isIndexablePath(string $path): bool
    {
        $path = '/' . ltrim($path, '/');

        // Parameterized routes can't be enumerated to a single concrete URL.
        if (str_contains($path, '{') || str_contains($path, '}')) {
            return false;
        }

        foreach ($this->excludePrefixes as $prefix) {
            // `/_` is a family of paths (`/_dev`, `/_studio`), not one segment.
            $family = str_ends_with($prefix, '_') && str_starts_with($path, $prefix);
            if ($family || $path === $prefix || str_starts_with($path, rtrim($prefix, '/') . '/')) {
                return false;
            }
        }

        return true;
    }

    private static function isEndpoint(Route $route, string $path): bool
    {
        foreach ((array) $route->getDefault('_middleware') as $middleware) {
            $name = is_string($middleware) ? strtolower(explode(':', $middleware, 2)[0]) : '';
            if (in_array($name, ['auth', 'can', 'token', 'api.auth', 'htmx', 'link', 'link.sign'], true)) {
                return true;
            }
        }

        $last = basename($path);

        return (
            str_contains($last, '.')
            || str_contains($path, '/api/')
            || str_starts_with($path, '/.')
            || str_starts_with($path, '/oauth/')
        );
    }

    /**
     * @param array<string, mixed> $raw
     * @return array{loc: string, lastmod?: string, changefreq: string, priority: string}|null
     */
    private function normalize(array $raw): ?array
    {
        $loc = isset($raw['loc']) ? trim((string) $raw['loc']) : '';
        if ($loc === '') {
            return null;
        }

        $loc = $this->absolute($loc);

        $entry = [
            'loc' => $loc,
            'changefreq' => (string) ( $raw['changefreq'] ?? $this->defaultChangefreq ),
            'priority' => $this->formatPriority($raw['priority'] ?? $this->defaultPriority),
        ];

        if (isset($raw['lastmod']) && is_string($raw['lastmod']) && $raw['lastmod'] !== '') {
            $entry['lastmod'] = $raw['lastmod'];
        }

        return $entry;
    }

    private function absolute(string $loc): string
    {
        if (preg_match('#^https?://#i', $loc) === 1) {
            return $loc;
        }

        return $this->baseUrl . '/' . ltrim($loc, '/');
    }

    private function formatPriority(mixed $priority): string
    {
        $value = is_numeric($priority) ? (float) $priority : $this->defaultPriority;
        $value = max(0.0, min(1.0, $value));

        return number_format($value, 1, '.', '');
    }

    /**
     * @param list<array{loc: string, lastmod?: string, changefreq: string, priority: string}> $entries
     */
    private function renderXml(array $entries): string
    {
        $writer = new \XMLWriter();
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('urlset');
        $writer->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        foreach ($entries as $entry) {
            $writer->startElement('url');
            $writer->writeElement('loc', $entry['loc']);

            if (isset($entry['lastmod'])) {
                $writer->writeElement('lastmod', $entry['lastmod']);
            }

            $writer->writeElement('changefreq', $entry['changefreq']);
            $writer->writeElement('priority', $entry['priority']);
            $writer->endElement();
        }

        $writer->endElement();
        $writer->endDocument();

        return $writer->outputMemory();
    }
}
