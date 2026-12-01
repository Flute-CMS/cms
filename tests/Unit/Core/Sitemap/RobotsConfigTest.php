<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Sitemap;

use Flute\Tests\Support\FluteTestCase;

/**
 * Sitemap config contract behind SitemapController::robots(), checked without booting the container.
 */
final class RobotsConfigTest extends FluteTestCase
{
    private function config(): array
    {
        return require self::projectPath('config/sitemap.php');
    }

    public function test_config_exposes_robots_lines_and_cache_ttl(): void
    {
        $config = $this->config();

        self::assertIsArray($config['robots']);
        self::assertNotEmpty($config['robots']);
        self::assertContains('User-agent: *', $config['robots']);
        self::assertIsInt($config['cache_ttl']);
        self::assertGreaterThan(0, $config['cache_ttl']);
    }

    public function test_excludes_cover_admin_api_auth(): void
    {
        $prefixes = $this->config()['exclude_prefixes'];

        self::assertContains('/admin', $prefixes);
        self::assertContains('/api', $prefixes);
        self::assertContains('/auth', $prefixes);
    }

    public function test_excludes_cover_internal_non_indexable_surfaces(): void
    {
        $prefixes = $this->config()['exclude_prefixes'];

        foreach ([
            '/metrics',
            '/live',
            '/offline',
            '/wire',
            '/sidebar',
            '/social/supplement',
            '/ik',
            '/sitemap.xml',
            '/robots.txt',
        ] as $expected) {
            self::assertContains($expected, $prefixes, $expected . ' must be an excluded prefix');
        }
    }

    public function test_robots_body_references_sitemap_when_composed(): void
    {
        // Mirrors SitemapController::robots() line composition.
        $appUrl = 'https://example.test';
        $lines = $this->config()['robots'];
        $lines[] = 'Sitemap: ' . rtrim($appUrl, '/') . '/sitemap.xml';

        $body = implode("\n", $lines) . "\n";

        self::assertStringContainsString('Sitemap: https://example.test/sitemap.xml', $body);
    }
}
