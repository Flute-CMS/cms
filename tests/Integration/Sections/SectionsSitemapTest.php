<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Sections\Services\SectionsSitemapProvider;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Sitemap\SitemapProviderRegistry;
use Flute\Core\Sitemap\SitemapService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SectionsSitemapTest extends IntegrationTestCase
{
    public function test_published_section_pages_are_contributed_to_the_sitemap(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);
        $slug = 'sm-' . bin2hex(random_bytes(4));
        $page = null;

        try {
            // the provider is registered in the shared registry at the module's boot
            $registry = $app->get(SitemapProviderRegistry::class);
            $provider = null;
            foreach ($registry->all() as $candidate) {
                if ($candidate instanceof SectionsSitemapProvider) {
                    $provider = $candidate;
                    break;
                }
            }
            self::assertNotNull($provider, 'SectionsSitemapProvider не зарегистрирован в SitemapProviderRegistry');

            $page = $service->create('Sitemap');
            $rev = $service->saveDraft(
                $page->id,
                [
                    'version' => 1,
                    'meta' => ['title' => 'S', 'slug' => $slug, 'seo' => ['description' => '']],
                    'sections' => [],
                ],
                0,
            );
            self::assertNull($this->locOf($provider, $slug), 'draft не индексируется');

            $rev = $service->publish($page->id, $rev);
            $entry = $this->locOf($provider, $slug);
            self::assertNotNull($entry, 'published страница обязана быть в sitemap');
            self::assertSame('/' . $slug, $entry['loc']);
            self::assertArrayHasKey('lastmod', $entry);

            $sitemap = new SitemapService($registry, 'http://localhost', (array) config('sitemap'));
            $locs = array_column($sitemap->collect(null), 'loc');
            self::assertContains('http://localhost/' . $slug, $locs);

            $service->unpublish($page->id, $rev);
            self::assertNull($this->locOf($provider, $slug), 'unpublished выпадает из sitemap');
        } finally {
            if ($page !== null && isset($page->id)) {
                SectionPage::query()->where('id', $page->id)->fetchOne()?->delete();
            }
            $app->get(SlugMap::class)->invalidate();
        }
    }

    /** @return ?array<string, mixed> */
    private function locOf(SectionsSitemapProvider $provider, string $slug): ?array
    {
        foreach ($provider->urls() as $url) {
            if (( $url['loc'] ?? '' ) === '/' . $slug) {
                return $url;
            }
        }

        return null;
    }
}
