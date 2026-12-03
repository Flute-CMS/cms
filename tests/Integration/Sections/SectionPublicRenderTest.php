<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\FooterSocial;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\Catalog\HeroSection;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Services\FooterSocialService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Catalog sections round-trip publicly; empty live results are never cached.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SectionPublicRenderTest extends IntegrationTestCase
{
    public function test_catalog_sections_render_publicly_after_publish(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();

        $registry = $app->get(SectionRegistry::class);
        foreach (['feature-cards', 'cta-banner', 'faq', 'hero', 'socials'] as $key) {
            self::assertTrue($registry->has($key), "секция {$key} не зарегистрирована");
        }

        $service = $app->get(SectionPageService::class);
        $slug = 'catalog-' . bin2hex(random_bytes(4));
        $page = null;

        try {
            $page = $service->create('Catalog');
            $rev = $service->saveDraft(
                $page->id,
                [
                    'version' => 1,
                    'meta' => ['title' => 'Catalog', 'slug' => $slug, 'seo' => ['description' => '']],
                    'sections' => [
                        [
                            'id' => 's_fc0001',
                            'type' => 'feature-cards',
                            'settings' => [
                                'title' => 'FC-МАРКЕР',
                                'columns' => '3',
                                'cards' => [
                                    ['icon' => 'sl.linear.star', 'title' => 'Карточка-М', 'text' => 'Текст-М'],
                                    ['icon' => '', 'title' => '', 'text' => ''], // an empty form row is dropped
                                ],
                            ],
                        ],
                        [
                            'id' => 's_cta001',
                            'type' => 'cta-banner',
                            'variant' => 'split',
                            'settings' => [
                                'title' => 'CTA-МАРКЕР',
                                'cta_label' => 'Join',
                                'cta_url' => 'https://discord.gg/x',
                                'accent' => '1',
                                'bg_color' => '#A1B2C3',
                            ],
                        ],
                        [
                            'id' => 's_faq001',
                            'type' => 'faq',
                            'settings' => [
                                'title' => 'FAQ-МАРКЕР',
                                'open_first' => '1',
                                'items' => [['question' => 'Вопрос-М', 'answer' => 'Ответ-М']],
                            ],
                        ],
                        // a missing server: an empty live result, no table is changed
                        [
                            'id' => 's_srv001',
                            'type' => 'hero',
                            'settings' => ['title' => 'SRV-МАРКЕР', 'server' => '999999'],
                        ],
                        ['id' => 's_soc001', 'type' => 'socials', 'settings' => ['title' => 'SOC-МАРКЕР']],
                    ],
                ],
                0,
            );
            $service->publish($page->id, $rev);

            $response = $this->dispatch($app, '/' . $slug);
            $html = (string) $response->getContent();
            self::assertSame(200, $response->getStatusCode());

            self::assertStringContainsString('fs-feature-cards', $html);
            self::assertStringContainsString('Карточка-М', $html);
            self::assertStringContainsString('fs-feature-cards__grid--3', $html);
            self::assertSame(1, substr_count($html, 'fs-feature-cards__card-title'));

            self::assertStringContainsString('fs-cta-banner', $html);
            self::assertStringContainsString('fs-v-split', $html);
            self::assertStringContainsString('CTA-МАРКЕР', $html);
            self::assertStringContainsString('background-color:#a1b2c3', $html);
            self::assertStringContainsString('https://discord.gg/x', $html);

            self::assertStringContainsString('fs-faq', $html);
            self::assertStringContainsString('Вопрос-М', $html);
            self::assertMatchesRegularExpression('/<details class="fs-faq__item"[^>]*open/', $html);

            self::assertStringContainsString('fs-hero', $html);
            self::assertStringContainsString('SRV-МАРКЕР', $html);
            self::assertStringNotContainsString('fs-hero__server', $html);

            self::assertStringContainsString('fs-socials', $html);
            self::assertStringContainsString('SOC-МАРКЕР', $html);

            $published = SectionPage::query()->where('id', $page->id)->fetchOne()->published;
            $serversEntry = null;
            foreach ($published['sections'] as $entry) {
                if ($entry['type'] === 'hero') {
                    $serversEntry = $entry;
                }
            }
            self::assertNotNull($serversEntry);
            $cacheKey = SectionRenderer::dataCacheKey(
                HeroSection::class,
                $serversEntry['settings'],
                'main',
                LocaleText::currentLocale(),
            );
            self::assertNull(cache()->get($cacheKey), 'пустой live-результат не должен кэшироваться');
            self::assertNull(cache()->get($cacheKey . '.error'));
        } finally {
            if ($page !== null && isset($page->id)) {
                SectionPage::query()->where('id', $page->id)->fetchOne()?->delete();
            }
            $app->get(SlugMap::class)->invalidate();
        }
    }

    public function test_hero_server_line_is_fail_soft_and_cached(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);
        $slug = 'servers-' . bin2hex(random_bytes(4));
        $page = null;
        $server = null;

        try {
            // a closed loopback UDP port fails soft at once, with no outside network
            $server = new Server();
            $server->name = 'Тестовый-М';
            $server->ip = '127.0.0.1';
            $server->port = 1;
            $server->mod = '730';
            $server->rcon = 'SECRET-RCON-МАРКЕР';
            $server->enabled = true;
            $server->save();

            $page = $service->create('Servers');
            $rev = $service->saveDraft(
                $page->id,
                [
                    'version' => 1,
                    'meta' => ['title' => 'Servers', 'slug' => $slug, 'seo' => ['description' => '']],
                    'sections' => [
                        [
                            'id' => 's_srv002',
                            'type' => 'hero',
                            'settings' => ['title' => 'SRV-LIVE', 'server' => (string) $server->id],
                        ],
                    ],
                ],
                0,
            );
            $service->publish($page->id, $rev);

            $response = $this->dispatch($app, '/' . $slug);
            $html = (string) $response->getContent();
            self::assertSame(200, $response->getStatusCode());
            self::assertStringContainsString('Тестовый-М', $html);
            self::assertStringContainsString('127.0.0.1:1', $html);
            self::assertStringContainsString(
                'is-offline',
                $html,
                'недоступный сервер рендерится offline, страница жива',
            );
            self::assertStringNotContainsString('SECRET-RCON-МАРКЕР', $html, 'проекция public-safe: rcon не утёк');

            $published = SectionPage::query()->where('id', $page->id)->fetchOne()->published;
            $settings = $published['sections'][0]['settings'];
            $cacheKey = SectionRenderer::dataCacheKey(
                HeroSection::class,
                $settings,
                'main',
                LocaleText::currentLocale(),
            );
            $cached = cache()->get($cacheKey);
            self::assertIsArray($cached, 'непустой live-результат должен кэшироваться');
            self::assertSame('Тестовый-М', $cached['server']['name']);
            self::assertArrayNotHasKey('rcon', $cached['server']);

            cache()->delete($cacheKey);
        } finally {
            if ($page !== null && isset($page->id)) {
                SectionPage::query()->where('id', $page->id)->fetchOne()?->delete();
            }
            if ($server !== null && isset($server->id)) {
                Server::query()->where('id', $server->id)->fetchOne()?->delete();
            }
            $app->get(SlugMap::class)->invalidate();
        }
    }

    public function test_socials_render_only_safe_projection(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        cache()->delete(FooterSocialService::CACHE_KEY);

        $service = $app->get(SectionPageService::class);
        $slug = 'socials-' . bin2hex(random_bytes(4));
        $page = null;
        $good = null;
        $evil = null;

        try {
            $good = new FooterSocial();
            $good->name = 'Discord-М';
            $good->url = 'https://discord.gg/example';
            $good->icon = 'si.brands.discord';
            $good->save();

            $evil = new FooterSocial();
            $evil->name = 'Evil-М';
            $evil->url = 'javascript:alert(1)';
            $evil->icon = 'tb.outline.skull';
            $evil->save();

            $page = $service->create('Socials');
            $rev = $service->saveDraft(
                $page->id,
                [
                    'version' => 1,
                    'meta' => ['title' => 'Socials', 'slug' => $slug, 'seo' => ['description' => '']],
                    'sections' => [
                        [
                            'id' => 's_soc002',
                            'type' => 'socials',
                            'settings' => ['title' => 'SOC-LIVE', 'show_labels' => '1'],
                        ],
                    ],
                ],
                0,
            );
            $service->publish($page->id, $rev);

            $response = $this->dispatch($app, '/' . $slug);
            $html = (string) $response->getContent();
            self::assertSame(200, $response->getStatusCode());

            // Check the section fragment only: the theme chrome renders footer socials too.
            $start = strpos($html, '<section class="fs fs-socials');
            self::assertNotFalse($start);
            $end = strpos($html, '</section>', $start);
            self::assertNotFalse($end);
            $sectionHtml = substr($html, $start, $end - $start);

            self::assertStringContainsString('https://discord.gg/example', $sectionHtml);
            self::assertStringContainsString('Discord-М', $sectionHtml, 'show_labels показывает название');
            self::assertStringNotContainsString('javascript:', $sectionHtml, 'небезопасный URL выброшен проекцией');
            self::assertStringNotContainsString('Evil-М', $sectionHtml);
        } finally {
            if ($page !== null && isset($page->id)) {
                SectionPage::query()->where('id', $page->id)->fetchOne()?->delete();
            }
            foreach ([$good, $evil] as $social) {
                if ($social !== null && isset($social->id)) {
                    FooterSocial::query()->where('id', $social->id)->fetchOne()?->delete();
                }
            }
            cache()->delete(FooterSocialService::CACHE_KEY);
            $app->get(SlugMap::class)->invalidate();
        }
    }

    private function dispatch(\Flute\Core\App $app, string $uri)
    {
        $request = FluteRequest::create($uri, 'GET');
        $app->bind(FluteRequest::class, $request);

        return $app->get(RouterInterface::class)->dispatch($request);
    }
}
