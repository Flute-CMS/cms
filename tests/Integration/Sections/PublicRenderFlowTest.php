<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PublicRenderFlowTest extends IntegrationTestCase
{
    public function test_published_page_renders_and_draft_stays_private(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);
        $slug = 'flow-' . bin2hex(random_bytes(4));
        $page = null;

        try {
            $page = $service->create('Flow');
            $rev = $service->saveDraft(
                $page->id,
                [
                    'version' => 1,
                    'meta' => ['title' => 'Flow', 'slug' => $slug, 'seo' => ['description' => '']],
                    'sections' => [
                        [
                            'id' => 's_hero01',
                            'type' => 'hero',
                            'variant' => 'cinematic',
                            'settings' => [
                                'title' => 'МАРКЕР-ГЕРОЯ',
                                'image' => 'assets/img/social-image.jpg',
                                'cta_label' => 'Discord',
                                'cta_url' => 'https://discord.gg/x',
                            ],
                        ],
                        [
                            'id' => 's_hide01',
                            'type' => 'rich-text',
                            'settings' => ['content' => '<p>СКРЫТЫЙ-МАРКЕР</p>'],
                            'hidden' => true,
                        ],
                        ['id' => 's_gone01', 'type' => 'deleted.module.section', 'settings' => ['anything' => 'kept']],
                    ],
                ],
                0,
            );

            $response = $this->dispatch($app, '/' . $slug);
            self::assertSame(404, $response->getStatusCode(), 'draft не должен быть публичным');

            $service->publish($page->id, $rev);

            $response = $this->dispatch($app, '/' . $slug);
            $html = (string) $response->getContent();
            self::assertSame(200, $response->getStatusCode());
            self::assertStringContainsString('МАРКЕР-ГЕРОЯ', $html);
            self::assertStringContainsString('fs-v-cinematic', $html);
            self::assertSame(1, substr_count(
                $html,
                'rel="preload" as="image" href="' . e(asset('assets/img/social-image.jpg')) . '"',
            ));
            self::assertStringNotContainsString('СКРЫТЫЙ-МАРКЕР', $html); // hidden section skipped
            self::assertStringNotContainsString('deleted.module.section', $html); // unknown section silently skipped
            self::assertStringContainsString('<!DOCTYPE html>', $html); // the theme's layout

            self::assertSame(404, $this->dispatch($app, '/no-such-page-xyz')->getStatusCode());
        } finally {
            if ($page !== null && isset($page->id)) {
                // Query-builder delete does not work here; delete the loaded entity.
                SectionPage::query()->where('id', $page->id)->fetchOne()?->delete();
            }
            $app->get(SlugMap::class)->invalidate();
        }
    }

    private function dispatch(\Flute\Core\App $app, string $uri): \Symfony\Component\HttpFoundation\Response
    {
        $request = FluteRequest::create($uri, 'GET');
        $app->bind(FluteRequest::class, $request);

        return $app->get(RouterInterface::class)->dispatch($request);
    }
}
