<?php

declare(strict_types = 1);

namespace Flute\Core\Controllers;

use Flute\Core\Router\Annotations\Route;
use Flute\Core\Router\Router;
use Flute\Core\Sitemap\RobotsLines;
use Flute\Core\Sitemap\SitemapService;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public SEO endpoints: GET /sitemap.xml and GET /robots.txt.
 * Routes are registered by SitemapServiceProvider; this directory is not auto-scanned.
 */
final class SitemapController extends BaseController
{
    public const CACHE_KEY = 'core.sitemap.xml.v1';

    public function __construct(
        private SitemapService $sitemap,
        private Router $router,
    ) {
    }

    #[Route(uri: '/sitemap.xml', methods: ['GET', 'HEAD'], name: 'sitemap.xml')]
    public function sitemap(): Response
    {
        $ttl = (int) config('sitemap.cache_ttl', 3600);

        $xml = $ttl > 0 ? cache()->callback(self::CACHE_KEY, fn(): string => $this->build(), $ttl) : $this->build();

        return new Response((string) $xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    #[Route(uri: '/robots.txt', methods: ['GET', 'HEAD'], name: 'sitemap.robots')]
    public function robots(): Response
    {
        $lines = config('sitemap.robots');
        if (!is_array($lines) || $lines === []) {
            $lines = ['User-agent: *', 'Allow: /'];
        }

        $lines = array_map(static fn($l): string => (string) $l, $lines);
        array_push($lines, ...RobotsLines::lines((string) config('sitemap.robots_extra', '')));
        $lines[] = 'Sitemap: ' . $this->sitemapUrl();

        return new Response(implode("\n", $lines) . "\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    private function build(): string
    {
        // Module URLs come through SitemapProviderRegistry; the empty 2nd arg emits no legacy status-only rows.
        return $this->sitemap->generate($this->router->getRoutes(), []);
    }

    private function sitemapUrl(): string
    {
        return rtrim((string) config('app.url'), '/') . '/sitemap.xml';
    }
}
