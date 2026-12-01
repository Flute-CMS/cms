<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Sitemap;

use Flute\Core\Contracts\SitemapProvider;
use Flute\Core\Sitemap\SitemapProviderRegistry;
use Flute\Core\Sitemap\SitemapService;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

final class SitemapServiceTest extends FluteTestCase
{
    private const BASE = 'https://example.test';

    private function config(): array
    {
        return [
            'max_urls' => 50000,
            'defaults' => ['changefreq' => 'weekly', 'priority' => 0.5],
            'exclude_prefixes' => [
                '/admin',
                '/api',
                '/auth',
                '/health',
                '/metrics',
                '/live',
                '/offline',
                '/wire',
                '/sidebar',
                '/social/supplement',
                '/ik',
                '/sitemap.xml',
                '/robots.txt',
            ],
            'robots' => ['User-agent: *', 'Allow: /'],
        ];
    }

    private function service(?SitemapProviderRegistry $registry = null): SitemapService
    {
        return new SitemapService($registry ?? new SitemapProviderRegistry(), self::BASE, $this->config());
    }

    private function routes(): RouteCollection
    {
        $rc = new RouteCollection();
        $rc->add('home', $this->get('/'));
        $rc->add('about', $this->get('/about'));
        $rc->add('admin.dashboard', $this->get('/admin/dashboard'));
        $rc->add('api.users', $this->get('/api/users'));
        $rc->add('auth.login', $this->get('/auth/login'));
        $rc->add('user.show', $this->get('/user/{id}'));
        $rc->add('post', $this->post('/contact'));

        return $rc;
    }

    private function get(string $path): Route
    {
        return new Route($path, [], [], [], '', [], ['GET']);
    }

    private function post(string $path): Route
    {
        return new Route($path, [], [], [], '', [], ['POST']);
    }

    public function test_generates_valid_urlset_xml(): void
    {
        $xml = $this->service()->generate($this->routes(), []);

        self::assertStringContainsString('<?xml version="1.0" encoding="UTF-8"?>', $xml);
        self::assertStringContainsString('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', $xml);

        $doc = new \DOMDocument();
        self::assertTrue($doc->loadXML($xml), 'sitemap XML must be well-formed');
        self::assertSame('urlset', $doc->documentElement->localName);
    }

    public function test_includes_published_builder_page_url(): void
    {
        $pages = [
            ['slug' => 'landing', 'lastmod' => '2026-06-01'],
            ['slug' => '/promo', 'lastmod' => null],
        ];

        $xml = $this->service()->generate($this->routes(), $pages);

        self::assertStringContainsString('<loc>' . self::BASE . '/landing</loc>', $xml);
        self::assertStringContainsString('<lastmod>2026-06-01</lastmod>', $xml);
        self::assertStringContainsString('<loc>' . self::BASE . '/promo</loc>', $xml);
    }

    public function test_includes_provider_contributed_url(): void
    {
        $registry = new SitemapProviderRegistry();
        $registry->register(new class implements SitemapProvider {
            public function urls(): iterable
            {
                yield ['loc' => '/news/hello', 'changefreq' => 'daily', 'priority' => 0.8];
                yield ['loc' => 'https://cdn.example.test/external'];
            }
        });

        $xml = $this->service($registry)->generate($this->routes(), []);

        self::assertStringContainsString('<loc>' . self::BASE . '/news/hello</loc>', $xml);
        self::assertStringContainsString('<changefreq>daily</changefreq>', $xml);
        self::assertStringContainsString('<priority>0.8</priority>', $xml);
        // Absolute provider loc is preserved as-is.
        self::assertStringContainsString('<loc>https://cdn.example.test/external</loc>', $xml);
    }

    public function test_excludes_admin_api_auth_and_parameterized_routes(): void
    {
        $xml = $this->service()->generate($this->routes(), []);

        self::assertStringNotContainsString('/admin/dashboard', $xml);
        self::assertStringNotContainsString('/api/users', $xml);
        self::assertStringNotContainsString('/auth/login', $xml);
        // Parameterized route cannot be enumerated.
        self::assertStringNotContainsString('{id}', $xml);
        self::assertStringNotContainsString('/user/', $xml);
        // POST-only route is not indexable.
        self::assertStringNotContainsString('/contact', $xml);
    }

    public function test_excludes_internal_non_indexable_routes(): void
    {
        // Monitoring, PWA shells and UI fragments answer 200 but must never be advertised as indexable.
        $rc = new RouteCollection();
        $rc->add('home', $this->get('/'));
        $rc->add('about', $this->get('/about'));
        $rc->add('metrics', $this->get('/metrics'));
        $rc->add('health.live', $this->get('/live'));
        $rc->add('offline', $this->get('/offline'));
        $rc->add('wire.fragment', $this->get('/wire'));
        $rc->add('sidebar.notifications', $this->get('/sidebar/notifications'));
        $rc->add('sidebar.notifications.all', $this->get('/sidebar/notifications/all'));
        $rc->add('sidebar.miniprofile', $this->get('/sidebar/miniprofile'));
        $rc->add('social.supplement', $this->get('/social/supplement'));
        $rc->add('ik.success', $this->get('/ik/success'));
        $rc->add('ik.fail', $this->get('/ik/fail'));
        $rc->add('sitemap.xml', $this->get('/sitemap.xml'));
        $rc->add('sitemap.robots', $this->get('/robots.txt'));

        $xml = $this->service()->generate($rc, []);

        foreach ([
            '/metrics',
            '/live',
            '/offline',
            '/wire',
            '/sidebar/notifications',
            '/sidebar/miniprofile',
            '/social/supplement',
            '/ik/success',
            '/ik/fail',
            '/sitemap.xml',
            '/robots.txt',
        ] as $excluded) {
            self::assertStringNotContainsString($excluded, $xml, $excluded . ' must be excluded from sitemap');
        }

        self::assertStringContainsString('<loc>' . self::BASE . '/about</loc>', $xml);
        self::assertStringContainsString('<loc>' . self::BASE . '/</loc>', $xml);
    }

    public function test_excludes_guarded_routes_files_and_module_api_branches(): void
    {
        $rc = new RouteCollection();
        $rc->add('about', $this->get('/about'));
        $rc->add('reauth', new Route('/reauth', ['_middleware' => ['auth']], [], [], '', [], ['GET']));
        $rc->add('fragment', new Route('/feed', ['_middleware' => ['htmx']], [], [], '', [], ['GET']));
        $rc->add(
            'admin.only',
            new Route('/staff', ['_middleware' => ['can:moderation.team']], [], [], '', [], ['GET']),
        );
        $rc->add('styles', $this->get('/cosmetics/nick-styles.css'));
        $rc->add('module.api', $this->get('/skins/api/catalog'));
        $rc->add('oidc', $this->get('/.well-known/openid-configuration'));
        $rc->add('oauth', $this->get('/oauth/authorize'));
        $rc->add('dev', $this->get('/_dev/ui-kit'));

        $xml = ( new SitemapService(new SitemapProviderRegistry(), self::BASE, ['exclude_prefixes' => ['/_']]
        + $this->config()) )->generate($rc, []);

        foreach ([
            '/reauth',
            '/feed',
            '/staff',
            'nick-styles',
            '/skins/api',
            'well-known',
            '/oauth',
            '/_dev',
        ] as $excluded) {
            self::assertStringNotContainsString($excluded, $xml, $excluded . ' must be excluded from sitemap');
        }
        self::assertStringContainsString('<loc>' . self::BASE . '/about</loc>', $xml);
    }

    public function test_indexes_static_get_routes_with_home_priority(): void
    {
        $xml = $this->service()->generate($this->routes(), []);

        self::assertStringContainsString('<loc>' . self::BASE . '/about</loc>', $xml);
        self::assertStringContainsString('<loc>' . self::BASE . '/</loc>', $xml);
        self::assertMatchesRegularExpression(
            '#<loc>'
            . preg_quote(self::BASE, '#')
            . '/</loc>\s*<changefreq>weekly</changefreq>\s*<priority>1.0</priority>#',
            $xml,
        );
    }

    public function test_skips_routes_marked_noindex(): void
    {
        $rc = new RouteCollection();
        $rc->add('search', new Route('/search', ['_noindex' => true], [], [], '', [], ['GET']));
        $rc->add('about', $this->get('/about'));

        $xml = $this->service()->generate($rc, []);

        self::assertStringNotContainsString('/search</loc>', $xml);
        self::assertStringContainsString('<loc>' . self::BASE . '/about</loc>', $xml);
    }

    public function test_deduplicates_by_loc(): void
    {
        $registry = new SitemapProviderRegistry();
        $registry->register(new class implements SitemapProvider {
            public function urls(): iterable
            {
                yield ['loc' => '/about'];
            }
        });

        $xml = $this->service($registry)->generate($this->routes(), []);

        self::assertSame(1, substr_count($xml, '<loc>' . self::BASE . '/about</loc>'));
    }

    public function test_caps_total_urls(): void
    {
        $config = $this->config();
        $config['max_urls'] = 2;
        $service = new SitemapService(new SitemapProviderRegistry(), self::BASE, $config);

        $entries = $service->collect($this->routes(), []);

        self::assertCount(2, $entries);
    }

    public function test_a_large_provider_is_read_only_up_to_the_cap(): void
    {
        $config = $this->config();
        $config['max_urls'] = 3;
        $registry = new SitemapProviderRegistry();
        $provider = new class implements SitemapProvider {
            public int $pulled = 0;

            public function urls(): iterable
            {
                for ($i = 0; $i < 1000; $i++) {
                    $this->pulled++;

                    yield ['loc' => '/item/' . $i];
                }
            }
        };
        $registry->register($provider);

        $entries = ( new SitemapService($registry, self::BASE, $config) )->collect(null, []);

        self::assertCount(3, $entries);
        self::assertLessThanOrEqual(4, $provider->pulled);
    }

    public function test_clamps_priority_into_valid_range(): void
    {
        $registry = new SitemapProviderRegistry();
        $registry->register(new class implements SitemapProvider {
            public function urls(): iterable
            {
                yield ['loc' => '/too-high', 'priority' => 5.0];
                yield ['loc' => '/too-low', 'priority' => -3];
            }
        });

        $xml = $this->service($registry)->generate(null, []);

        self::assertStringContainsString('<priority>1.0</priority>', $xml);
        self::assertStringContainsString('<priority>0.0</priority>', $xml);
    }

    public function test_provider_urls_under_excluded_prefix_are_filtered(): void
    {
        // Provider URLs go through the route exclude-prefix filter: a hostile provider must not re-surface /admin.
        $registry = new SitemapProviderRegistry();
        $registry->register(new class implements SitemapProvider {
            public function urls(): iterable
            {
                yield ['loc' => '/admin/secret'];
                yield ['loc' => '/api/internal'];
                yield ['loc' => '/news/public'];
                // Absolute off-site URLs remain allowed by the existing contract.
                yield ['loc' => 'https://cdn.example.test/asset'];
            }
        });

        $xml = $this->service($registry)->generate(null, []);

        self::assertStringNotContainsString('/admin/secret', $xml);
        self::assertStringNotContainsString('/api/internal', $xml);
        self::assertStringContainsString('<loc>' . self::BASE . '/news/public</loc>', $xml);
        self::assertStringContainsString('<loc>https://cdn.example.test/asset</loc>', $xml);
    }

    public function test_the_owner_exclusions_leave_out_routes_and_provider_addresses_under_them(): void
    {
        $registry = new SitemapProviderRegistry();
        $registry->register(new class implements SitemapProvider {
            public function urls(): iterable
            {
                yield ['loc' => '/news/archive/2020'];
                yield ['loc' => '/news/today'];
                yield ['loc' => '/newsletter'];
                yield ['loc' => 'https://cdn.example.test/news/archive'];
            }
        });
        $config = ['exclude_paths' => ['news/archive/', '/about']] + $this->config();

        $xml = ( new SitemapService($registry, self::BASE, $config) )->generate($this->routes(), []);

        self::assertStringNotContainsString(self::BASE . '/news/archive/2020', $xml);
        self::assertStringNotContainsString(self::BASE . '/about<', $xml);
        self::assertStringContainsString('<loc>' . self::BASE . '/news/today</loc>', $xml);
        self::assertStringContainsString('<loc>' . self::BASE . '/newsletter</loc>', $xml);
        self::assertStringContainsString('<loc>https://cdn.example.test/news/archive</loc>', $xml);
    }

    public function test_broken_provider_does_not_abort_sitemap(): void
    {
        $registry = new SitemapProviderRegistry();
        $registry->register(new class implements SitemapProvider {
            public function urls(): iterable
            {
                throw new \RuntimeException('boom');
            }
        });
        $registry->register(new class implements SitemapProvider {
            public function urls(): iterable
            {
                yield ['loc' => '/half-read'];

                throw new \RuntimeException('boom while reading');
            }
        });
        $registry->register(new class implements SitemapProvider {
            public function urls(): iterable
            {
                yield ['loc' => '/survivor'];
            }
        });

        $xml = $this->service($registry)->generate(null, []);

        self::assertStringContainsString('<loc>' . self::BASE . '/survivor</loc>', $xml);
    }
}
