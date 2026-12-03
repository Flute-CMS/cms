<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Sections;

use Flute\Admin\UI\PageContext;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Studio\Content\ContentEditor;
use Flute\Core\Modules\Studio\Site\PendingChanges;
use Flute\Core\Modules\Studio\Site\PublishedSite;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SitePublisher;
use Flute\Core\Modules\Studio\Skin\SkinPublisher;
use Flute\Core\Modules\Studio\Wire\StudioSiteSurface;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Publish / rollback / discard against the real MySQL schema from the site_layers migration. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SitePublishFlowTest extends IntegrationTestCase
{
    public function test_publish_rollback_and_discard_round_trip(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $layers = $app->get(SiteLayers::class);
        $publisher = $app->get(SitePublisher::class);

        try {
            $this->wipe();

            $layers->write('css', 'body{color:red}', 0);
            $first = $publisher->publish(['css'], []);
            self::assertGreaterThan(0, $first);
            self::assertSame('body{color:red}', ( new PublishedSite($layers, cache: false) )->layer('css'));

            $layers->write('css', 'body{color:blue}', 1);
            $publisher->publish(['css'], []);
            $layers->write('css', 'body{color:green}', 2);

            $publisher->rollback($first);
            self::assertSame('body{color:red}', $layers->get('css')['published']);
            self::assertSame('body{color:green}', $layers->get('css')['draft']);
            self::assertSame(['css'], $layers->dirty());

            $publisher->discard();
            self::assertSame('body{color:red}', $layers->get('css')['draft']);
            self::assertSame([], $layers->dirty());
            self::assertCount(3, $publisher->history());

            // Same value republished in the same second: MySQL reports 0 affected rows, which must not read as stale.
            $layers->publish('css', 'body{color:red}', $layers->get('css')['revision']);
        } finally {
            $this->wipe();
        }
    }

    public function test_theme_publish_carries_the_sheet_hash(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $layers = $app->get(SiteLayers::class);

        try {
            $this->wipe();

            $layers->write('theme', ['delta' => ['density' => 'compact']], 0);
            $app->get(SitePublisher::class)->publish(['theme'], []);

            $published = $layers->get('theme')['published'];
            self::assertIsArray($published);
            self::assertMatchesRegularExpression('/^[a-f0-9]{16}$/', (string) $published[SkinPublisher::HASH_KEY]);
            self::assertSame([], $layers->dirty());
        } finally {
            $this->wipe();
        }
    }

    public function test_never_published_page_with_a_slug_is_pending_and_publishes(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);
        $publisher = $app->get(SitePublisher::class);
        $slug = 'pub-new-' . bin2hex(random_bytes(4));
        $fresh = $service->create('Fresh');
        $bare = $service->create('No slug');

        try {
            $this->wipe();
            $service->saveDraft(
                $fresh->id,
                [
                    'version' => 1,
                    'meta' => ['title' => 'Fresh', 'slug' => $slug, 'seo' => ['description' => '']],
                    'sections' => [],
                ],
                0,
            );

            $pages = array_column($publisher->pending()['pages'], null, 'id');
            self::assertTrue($pages[$fresh->id]['new'] ?? null);
            self::assertArrayNotHasKey($bare->id, $pages, 'a draft without a slug cannot go live');

            $rows = array_column(
                PendingChanges::rows(
                    $publisher->pending(),
                    static fn(string $key): string => $key,
                    static fn(string $key): string => $key,
                ),
                null,
                'key',
            );
            self::assertSame('studio.site.page_new', $rows['page:' . $fresh->id]['detail']);

            self::assertGreaterThan(0, $publisher->publish([], [$fresh->id]));
            $live = SectionPage::query()->where('id', $fresh->id)->fetchOne();
            self::assertInstanceOf(SectionPage::class, $live);
            self::assertNotNull($live->published);
            self::assertSame($slug, $live->slug);
            self::assertArrayNotHasKey($fresh->id, array_column($publisher->pending()['pages'], null, 'id'));
        } finally {
            foreach ([$fresh, $bare] as $page) {
                $row = SectionPage::query()->where('id', $page->id)->fetchOne();
                if ($row instanceof SectionPage) {
                    $row->delete();
                }
            }
            $this->wipe();
        }
    }

    public function test_pending_and_badge_list_only_what_the_editor_may_publish(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $layers = $app->get(SiteLayers::class);
        $surface = $app->get(StudioSiteSurface::class);

        try {
            $this->wipe();
            $layers->write('css', 'body{color:red}', 0);
            $layers->write('theme', ['delta' => ['density' => 'compact']], 0);

            $all = static fn(array $rights): bool => true;
            $noCss = static fn(array $rights): bool => !in_array(ContentEditor::CSS_PERMISSION, $rights, true);
            $rows = static fn(callable $can): array => array_column(
                self::siteState($app, $surface, 'pending', $can)['rows'],
                'layer',
            );

            self::assertContains('css', $rows($all));
            self::assertNotContains('css', $rows($noCss), 'no CSS right: no CSS row');
            self::assertNotContains('blocks', $rows($noCss));
            self::assertContains('theme', $rows($noCss));

            $css = $app->get(SitePublisher::class)->pending()['layers']['css'];
            self::assertSame(
                self::siteState($app, $surface, 'status', $all)['count'] - $css,
                self::siteState($app, $surface, 'status', $noCss)['count'],
                'the badge leaves out what this editor cannot publish',
            );
        } finally {
            $this->wipe();
        }
    }

    /** @param callable(array<string>): bool $can */
    private static function siteState(App $app, StudioSiteSurface $surface, string $action, callable $can): array
    {
        $context = new PageContext(input: [], routeParams: [], authorizer: $can);
        $descriptor = $surface->actions($context)->get($action);
        self::assertNotNull($descriptor);

        $result = $descriptor->run($context, static fn(string $class) => $app->get($class));

        foreach ($result->operations() as $operation) {
            if ($operation['event'] === StudioSiteSurface::EVENT_STATE) {
                return (array) $operation['payload'];
            }
        }

        self::fail('no site state');
    }

    private function wipe(): void
    {
        db()->delete(SiteLayers::TABLE)->run();
        db()->delete(SitePublisher::VERSIONS)->run();
    }
}
