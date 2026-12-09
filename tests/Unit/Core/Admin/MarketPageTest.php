<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Marketplace\Support\MarketPage;
use Flute\Tests\Support\FluteTestCase;

final class MarketPageTest extends FluteTestCase
{
    private const API = 'https://api.flute-cms.com';

    private const CDN = 'https://cdn.flute-cms.com/module-files/shop/3.0.3/';

    public function test_a_page_in_the_admin_language_keeps_text_media_requirements_and_notes(): void
    {
        $page = MarketPage::from(self::shop(), 'ru', self::API, ['cdn.flute-cms.com']);

        self::assertSame('Игроки покупают привилегии.', $page['summary']);
        self::assertSame('Товар собирается из наград.', $page['about']);
        self::assertCount(3, $page['features']);
        self::assertSame(
            ['type' => 'video', 'url' => self::CDN . 'a', 'webm' => self::CDN . 'b', 'poster' => self::CDN . 'c'],
            $page['features'][0]['media'],
        );
        self::assertSame('https://docs.flute-cms.com/ru/catalog/shop#orders', $page['features'][0]['docs']);
        self::assertSame(
            ['type' => 'image', 'url' => self::CDN . 'd', 'webm' => null, 'poster' => null],
            $page['features'][1]['media'],
        );
        self::assertNull($page['features'][2]['media']);
        self::assertSame(
            [
                ['text' => 'Плагин GameLink на сервере', 'docs' => 'https://docs.flute-cms.com/ru/servers/flute-link'],
                ['text' => 'Ключ Steam Web API', 'docs' => null],
            ],
            $page['conditions'],
        );
        self::assertSame(
            ['flute' => '^2.0', 'php' => '>=8.2', 'modules' => ['rewards' => '>=1.0.0']],
            $page['requires'],
        );
        self::assertSame(
            [['slug' => 'monitoring', 'name' => 'Мониторинг', 'constraint' => '>=1.0.0']],
            $page['suggests'],
        );
        self::assertSame(
            [['version' => '3.0.3', 'date' => '2026-11-28T02:42:07+05:00', 'changes' => '- Сравнение уровней']],
            $page['versions'],
        );
    }

    public function test_a_language_the_module_lacks_falls_back_to_english_then_russian(): void
    {
        $raw = self::shop();
        $raw['market']['locales']['en'] = ['summary' => 'Players buy privileges.', 'features' => []];

        self::assertSame('Players buy privileges.', MarketPage::from($raw, 'de', self::API, [])['summary']);
        self::assertSame(
            'https://docs.flute-cms.com/en/catalog/shop',
            MarketPage::from(
                [
                    'market' => [
                        'locales' => [
                            'en' => [
                                'summary' => 'S',
                                'features' => [['title' => 'T', 'text' => 'X', 'docs' => 'catalog/shop']],
                            ],
                        ],
                    ],
                ],
                'de',
                self::API,
                [],
            )['features'][0]['docs'],
        );

        unset($raw['market']['locales']['en']);
        self::assertSame('Игроки покупают привилегии.', MarketPage::from($raw, 'de', self::API, [])['summary']);
    }

    public function test_media_from_a_host_other_than_the_platform_is_dropped(): void
    {
        $hosts = ['cdn.flute-cms.com'];
        foreach ([
            'https://cdn.flute-cms.com@evil.test/x.webp',
            'https://evil.test/cdn.flute-cms.com/x.webp',
            'https://evilflute-cms.com/x.webp',
            'http://cdn.flute-cms.com/x.webp',
            '//cdn.flute-cms.com/x.webp',
            'javascript:alert(1)//cdn.flute-cms.com',
            'data:image/webp;base64,AAAA',
            'http://localhost:8333/x.webp',
        ] as $url) {
            $page = MarketPage::from(self::withMedia(['type' => 'image', 'url' => $url]), 'en', self::API, $hosts);
            self::assertNull($page['features'][0]['media'], $url);
        }

        $own = MarketPage::from(
            self::withMedia(['type' => 'image', 'url' => 'https://api.flute-cms.com/x.webp']),
            'en',
            self::API,
            [],
        );
        self::assertNotNull($own['features'][0]['media']);
    }

    public function test_loopback_media_count_only_while_the_platform_itself_is_on_loopback(): void
    {
        $media = ['type' => 'image', 'url' => 'http://localhost:8333/bucket/x'];

        self::assertNotNull(
            MarketPage::from(self::withMedia($media), 'en', 'http://127.0.0.1:18090', [])['features'][0]['media'],
        );
        self::assertNull(
            MarketPage::from(self::withMedia($media), 'en', self::API, ['cdn.flute-cms.com'])['features'][0]['media'],
        );
    }

    public function test_a_clip_without_a_poster_is_shown_as_text_only(): void
    {
        $page = MarketPage::from(
            self::withMedia(['type' => 'video', 'url' => self::CDN . 'a']),
            'en',
            self::API,
            ['cdn.flute-cms.com'],
        );

        self::assertNull($page['features'][0]['media']);
    }

    public function test_a_docs_path_that_could_leave_the_documentation_is_not_linked(): void
    {
        foreach ([
            'https://evil.test',
            '//evil.test',
            '../admin',
            'catalog/../../x',
            'a b',
            'javascript:alert(1)',
            'catalog//shop',
        ] as $docs) {
            $raw = [
                'market' => [
                    'locales' => [
                        'en' => [
                            'summary' => 'S',
                            'features' => [['title' => 'T', 'text' => 'X', 'docs' => $docs]],
                        ],
                    ],
                ],
            ];
            self::assertNull(MarketPage::from($raw, 'en', self::API, [])['features'][0]['docs'], $docs);
        }
    }

    public function test_text_is_cut_to_the_catalogue_limits(): void
    {
        $raw = [
            'market' => [
                'locales' => ['en' => [
                    'summary' => str_repeat('s', 500),
                    'about' => str_repeat('a', 5000),
                    'features' => array_fill(0, 20, ['title' => str_repeat('t', 200), 'text' => str_repeat('x', 900)]),
                ]],
            ],
        ];

        $page = MarketPage::from($raw, 'en', self::API, []);

        self::assertSame(160, mb_strlen($page['summary']));
        self::assertSame(1500, mb_strlen($page['about']));
        self::assertCount(12, $page['features']);
        self::assertSame(80, mb_strlen($page['features'][0]['title']));
        self::assertSame(280, mb_strlen($page['features'][0]['text']));
    }

    public function test_an_empty_or_malformed_answer_gives_an_empty_page(): void
    {
        $empty = [
            'summary' => '',
            'about' => '',
            'features' => [],
            'conditions' => [],
            'requires' => ['flute' => '', 'php' => '', 'modules' => []],
            'suggests' => [],
            'versions' => [],
        ];

        foreach ([
            [],
            ['market' => 'x', 'requires' => 7, 'suggests' => 'monitoring', 'versions' => [1, null, 'x']],
            ['market' => ['locales' => ['en' => ['summary' => '', 'features' => [['title' => 'T', 'text' => 'X']]]]]],
            ['market' => ['locales' => ['en' => ['summary' => ['x'], 'features' => 'none']]]],
            [
                'requires' => ['flute' => ['^2'], 'modules' => ['../x' => '1', 'ok' => ['1'], 5 => '1']],
                'suggests' => [['slug' => 'Bad Slug', 'name' => 'X'], ['slug' => 'ok', 'name' => '']],
                'versions' => [['version' => '<script>'], ['version' => ['1.0']]],
            ],
        ] as $raw) {
            self::assertSame($empty, MarketPage::from($raw, 'en', self::API, ['cdn.flute-cms.com']));
        }
    }

    /** @return array<string, mixed> */
    private static function shop(): array
    {
        return [
            'product' => ['slug' => 'shop', 'name' => 'Магазин'],
            'market' => [
                'games' => ['cs2'],
                'locales' => [
                    'ru' => [
                        'summary' => '  Игроки покупают привилегии.  ',
                        'about' => 'Товар собирается из наград.',
                        'features' => [
                            [
                                'title' => 'Витрина',
                                'text' => 'Товары по категориям.',
                                'docs' => 'catalog/shop#orders',
                                'media' => [
                                    'type' => 'video',
                                    'url' => self::CDN . 'a',
                                    'webm' => self::CDN . 'b',
                                    'poster' => self::CDN . 'c',
                                ],
                            ],
                            [
                                'title' => 'Уровни',
                                'text' => 'В одной таблице.',
                                'media' => ['type' => 'image', 'url' => self::CDN . 'd'],
                            ],
                            ['title' => 'Скидки', 'text' => 'И промокоды.'],
                            ['title' => '', 'text' => 'Без заголовка не показывается.'],
                        ],
                        'needs' => [
                            ['text' => ' Плагин GameLink на сервере ', 'docs' => 'servers/flute-link'],
                            ['text' => 'Ключ Steam Web API', 'docs' => 'https://evil.test'],
                            ['text' => ''],
                        ],
                    ],
                ],
            ],
            'requires' => ['php' => '>=8.2', 'flute' => '^2.0', 'modules' => ['rewards' => '>=1.0.0']],
            'suggests' => [['slug' => 'monitoring', 'name' => 'Мониторинг', 'constraint' => '>=1.0.0']],
            'versions' => [[
                'version' => '3.0.3',
                'released_at' => '2026-11-28T02:42:07+05:00',
                'changelog_md' => '- Сравнение уровней',
            ]],
        ];
    }

    /**
     * @param array<string, mixed> $media
     * @return array<string, mixed>
     */
    private static function withMedia(array $media): array
    {
        return [
            'market' => [
                'locales' => [
                    'en' => [
                        'summary' => 'S',
                        'features' => [['title' => 'T', 'text' => 'X', 'media' => $media]],
                    ],
                ],
            ],
        ];
    }
}
