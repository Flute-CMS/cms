<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Sections;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Cache\CacheKeys;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Modules\Studio\Components\ComponentStore;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Polls only when bound to a source; the e2e cannot show it, components reach visitors only via a site-wide publish.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class LiveComponentTest extends IntegrationTestCase
{
    public function test_a_published_component_with_a_source_polls_its_fragment(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $layers = $app->get(SiteLayers::class);
        $pages = $app->get(SectionPageService::class);
        $db = $app->get(DatabaseInterface::class);

        $stored = $db->table('site_layers')->select()->where('layer', 'components')->fetchAll()[0] ?? null;
        $row = $layers->get('components');
        $key = 'live-' . bin2hex(random_bytes(3));
        $slug = 'live-' . bin2hex(random_bytes(4));
        $page = null;

        try {
            $layers->publish(
                'components',
                ( is_array($row['published']) ? $row['published'] : [] )
                + [
                    $key => ComponentStore::definition([
                        'label' => 'Live list',
                        'html' => '<ul data-lx-live="30s">{{#items}}<li>{{title}}</li>{{/items}}</ul>',
                    ]),
                ],
                $row['revision'],
                false,
            );
            cache()->deleteImmediately(CacheKeys::STUDIO_SITE_PUBLISHED);

            $items = ['component' => $key, 'items' => [['title' => 'МАРКЕР-СТРОКИ']]];
            $page = $pages->create('Live');
            $pages->publish(
                $page->id,
                $pages->saveDraft(
                    $page->id,
                    [
                        'version' => 1,
                        'meta' => ['title' => 'Live', 'slug' => $slug, 'seo' => ['description' => '']],
                        'sections' => [
                            [
                                'id' => 'c_live01',
                                'type' => 'studio.component',
                                'settings' => $items + ['source' => 'servers'],
                            ],
                            ['id' => 'c_stat01', 'type' => 'studio.component', 'settings' => $items],
                        ],
                    ],
                    0,
                ),
            );

            $live = '/_sections/live/page/' . $page->id . '/c_live01';
            $html = (string) $this->dispatch($app, '/' . $slug)->getContent();

            self::assertStringContainsString(
                'hx-get="' . $live . '"',
                $html,
                'the bound component asks for its fragment',
            );
            self::assertStringContainsString('hx-trigger="every 30s', $html);
            self::assertStringNotContainsString('/c_stat01"', $html, 'the unbound one never polls');
            self::assertSame(1, substr_count($html, 'data-lx-live='), 'and loses the hook');

            $fragment = $this->dispatch($app, $live);
            $body = (string) $fragment->getContent();

            self::assertSame(200, $fragment->getStatusCode());
            self::assertStringContainsString('no-store', (string) $fragment->headers->get('Cache-Control'));
            self::assertStringContainsString('data-fs-id="c_live01"', $body);
            self::assertStringContainsString('hx-get="' . $live . '"', $body, 'the swapped block keeps polling');
            self::assertStringNotContainsString('<html', $body, 'the block alone, no layout');
            self::assertSame(
                404,
                $this->dispatch($app, '/_sections/live/page/' . $page->id . '/c_stat01')->getStatusCode(),
            );

            // A poll for a block that is gone ends the polling without touching what is on screen.
            $gone = $this->dispatch($app, '/_sections/live/page/' . $page->id . '/c_gone01', true);
            self::assertSame(286, $gone->getStatusCode());
            self::assertSame('none', $gone->headers->get('HX-Reswap'));
            self::assertSame(200, $this->dispatch($app, $live, true)->getStatusCode());

            // A page taken off the site keeps its published document; its blocks have no address any more.
            $row = SectionPage::query()->where('id', $page->id)->fetchOne();
            self::assertInstanceOf(SectionPage::class, $row);
            $row->publishedAt = null;
            $row->save();
            self::assertSame(404, $this->dispatch($app, $live)->getStatusCode());
        } finally {
            // Back to the row as it was (no row at all on a clone that never had components).
            $stored === null
                ? $db->table('site_layers')->delete(['layer' => 'components'])->run()
                : $db
                    ->table('site_layers')
                    ->update(array_intersect_key($stored, ['published' => 1, 'published_revision' => 1]))
                    ->where('layer', 'components')
                    ->run();
            cache()->deleteImmediately(CacheKeys::STUDIO_SITE_PUBLISHED);
            if ($page !== null) {
                SectionPage::query()->where('id', $page->id)->fetchOne()?->delete();
            }
            $app->get(SlugMap::class)->invalidate();
        }
    }

    private function dispatch(
        \Flute\Core\App $app,
        string $uri,
        bool $poll = false,
    ): \Symfony\Component\HttpFoundation\Response {
        $request = FluteRequest::create($uri, 'GET', server: $poll ? ['HTTP_HX_REQUEST' => 'true'] : []);
        $app->bind(FluteRequest::class, $request);

        return $app->get(RouterInterface::class)->dispatch($request);
    }
}
