<?php

declare(strict_types = 1);

namespace Flute\Core\Localization {
    require_once dirname(__DIR__, 2) . '/Support/localization_config_stub.php';
}

namespace Flute\Tests\Unit\Studio {
    use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
    use Flute\Core\Modules\Sections\Document\DocumentTranslations;
    use Flute\Core\Modules\Sections\Sections\Catalog;
    use Flute\Core\Modules\Sections\Sections\SectionRegistry;
    use Flute\Core\Modules\Studio\Fonts\FontRegistry;
    use Flute\Core\Modules\Studio\Skin\SkinSchema;
    use Flute\Core\Modules\Studio\Starters\StarterBuilder;
    use Flute\Core\Modules\Studio\Starters\StarterCatalog;
    use Flute\Tests\Support\FluteTestCase;
    use PHPUnit\Framework\Attributes\DataProvider;

    /** Every game starter becomes valid page documents for this site, in its language, with the other one alongside. */
    final class StarterBuilderTest extends FluteTestCase
    {
        private const CORE = [
            Catalog\HeroSection::class,
            Catalog\RichTextSection::class,
            Catalog\FeatureCardsSection::class,
            Catalog\CtaBannerSection::class,
            Catalog\FaqSection::class,
            Catalog\SocialsSection::class,
            Catalog\RowSection::class,
            Catalog\StackSection::class,
        ];

        private SectionRegistry $registry;

        protected function setUp(): void
        {
            $GLOBALS['__lt_config'] = ['lang.locale' => 'en', 'lang.available' => ['en', 'ru', 'de']];
            $this->registry = new SectionRegistry();
            foreach (self::CORE as $class) {
                $this->registry->register($class);
            }
        }

        private static function env(string $base, bool $store = true): array
        {
            return [
                'base' => $base,
                'locales' => ['en', 'ru', 'de'],
                'store' => $store,
                'servers' => '',
                'extra' => [],
                'presets' => ['hero.spotlight' => ['key' => 'hero.spotlight', 'version' => '1.0.0', 'type' => 'hero']],
                'slugs' => [
                    'home' => 'home',
                    'servers' => 'servers',
                    'rules' => 'server-rules',
                    'donate' => 'donate',
                    'contacts' => 'contacts',
                ],
            ];
        }

        /** @return array<string, array{0: string}> */
        public static function starters(): array
        {
            $out = [];
            foreach (array_keys(( new StarterCatalog() )->all()) as $key) {
                $out[$key] = [$key];
            }

            return $out;
        }

        public function test_the_catalog_has_every_game_in_order(): void
        {
            self::assertSame(
                ['cs2', 'cs16', 'rust', 'minecraft', 'scpsl', 'gmod', 'universal'],
                array_keys(( new StarterCatalog() )->all()),
            );
        }

        #[DataProvider('starters')]
        public function test_each_page_normalizes_with_both_languages(string $key): void
        {
            $starter = ( new StarterCatalog() )->get($key);
            $normalizer = new DocumentNormalizer($this->registry);

            foreach (['ru', 'en'] as $base) {
                $pages = ( new StarterBuilder($this->registry) )->pages($starter, self::env($base));
                self::assertSame(
                    ['home', 'rules', 'servers', 'donate', 'contacts'],
                    array_column($pages, 'role'),
                    $key,
                );

                foreach ($pages as $page) {
                    $clean = DocumentTranslations::stamp($normalizer->normalize($page['doc']), $this->registry);
                    $other = $base === 'ru' ? 'en' : 'ru';
                    $texts = DocumentTranslations::texts($clean, $this->registry);

                    self::assertNotEmpty($clean['sections'], "{$key}/{$page['role']}");
                    self::assertSame($page['slug'], $clean['meta']['slug']);
                    // Every text of the page exists in the other language too, and none is stale.
                    self::assertSame(
                        array_keys($texts),
                        array_keys($clean['i18n'][$other]),
                        "{$key}/{$page['role']}/{$base}",
                    );
                    foreach ($clean['i18n'][$other] as $textKey => $entry) {
                        self::assertSame('ok', DocumentTranslations::state($entry, $texts[$textKey]['text']));
                    }
                    self::assertArrayNotHasKey(
                        'de',
                        $clean['i18n'],
                        'a language the starter does not speak is left alone',
                    );
                }
            }
        }

        #[DataProvider('starters')]
        public function test_theme_tokens_are_all_valid(string $key): void
        {
            $theme = ( new StarterCatalog() )->get($key)['theme'];

            self::assertSame([], SkinSchema::validate($theme['delta'])['dropped'], $key);
            self::assertMatchesRegularExpression('/^flute\.[a-z]+$/', $theme['preset']);
            foreach ($theme['fonts'] as $slug) {
                if (!isset(FontRegistry::SYSTEM[$slug])) {
                    self::assertDirectoryExists(
                        self::projectPath('public/assets/fonts/' . $slug),
                        "{$key}: font {$slug}",
                    );
                }
            }
        }

        public function test_links_resolve_to_this_sites_pages_and_the_store(): void
        {
            $starter = ( new StarterCatalog() )->get('cs2');
            $pages = array_column(
                ( new StarterBuilder($this->registry) )->pages($starter, self::env('en')),
                'doc',
                'role',
            );

            self::assertSame('/servers', $pages['home']['sections'][0]['settings']['cta_url']);
            self::assertSame('/lk', $pages['donate']['sections'][0]['settings']['cta_url']);
            self::assertSame(
                ['key' => 'hero.spotlight', 'version' => '1.0.0'],
                $pages['home']['sections'][0]['preset'],
            );
            self::assertArrayNotHasKey(
                'preset',
                $pages['home']['sections'][2],
                'a look this site does not have is not referenced',
            );
        }

        public function test_no_payments_no_donate_page(): void
        {
            $starter = ( new StarterCatalog() )->get('rust');

            self::assertNotContains('donate', array_column(
                StarterBuilder::included($starter, self::env('ru', false)),
                'role',
            ));
        }

        public function test_a_module_server_block_takes_the_servers_slot(): void
        {
            $env =
                ['servers' => 'hero', 'extra' => [['type' => 'faq', 'title' => ['ru' => 'Статус', 'en' => 'Status']]]]
                + self::env('ru');
            $starter = ( new StarterCatalog() )->get('universal');
            $pages = array_column(( new StarterBuilder($this->registry) )->pages($starter, $env), 'doc', 'role');
            $types = array_column($pages['servers']['sections'], 'type');

            self::assertSame(['hero', 'hero', 'faq'], $types);
            self::assertSame('Статус', $pages['servers']['sections'][2]['settings']['title']);
            self::assertSame('Status', $pages['servers']['i18n']['en']['st_servers_3:title']['t']);
        }

        public function test_without_a_module_server_block_the_servers_slot_is_dropped(): void
        {
            $starter = ( new StarterCatalog() )->get('universal');
            $pages = array_column(
                ( new StarterBuilder($this->registry) )->pages($starter, self::env('ru')),
                'doc',
                'role',
            );

            self::assertSame(['hero'], array_column($pages['servers']['sections'], 'type'));
        }

        public function test_needs_gate_pages_and_blocks_on_what_the_site_has(): void
        {
            $starter = [
                'pages' => [
                    ['role' => 'a', 'needs' => 'block:example.list', 'sections' => []],
                    ['role' => 'b', 'needs' => '!block:example.list', 'sections' => []],
                    ['role' => 'c', 'needs' => ['store', 'block:faq'], 'sections' => []],
                    ['role' => 'd', 'needs' => 'typo', 'sections' => []],
                    ['role' => 'e', 'sections' => []],
                ],
            ];
            $roles = static fn(array $env): array => array_column(StarterBuilder::included($starter, $env), 'role');

            self::assertSame(['b', 'c', 'e'], $roles(['store' => true, 'blocks' => ['faq']] + self::env('en')));
            self::assertSame(['a', 'e'], $roles(['store' => false, 'blocks' => ['faq', 'example.list']]
            + self::env('en')));

            $page = [
                'role' => 'home',
                'title' => 'x',
                'sections' => [
                    ['type' => 'faq', 'needs' => 'block:example.list', 'settings' => ['title' => 'With']],
                    ['type' => 'faq', 'needs' => '!block:example.list', 'settings' => ['title' => 'Without']],
                    ['type' => 'example.missing'],
                ],
            ];
            $env = ['blocks' => ['faq']] + self::env('en');
            $doc = ( new StarterBuilder($this->registry) )->doc($page, $env);

            self::assertSame(['Without'], array_column(array_column($doc['sections'], 'settings'), 'title'));
            self::assertSame(['example.list', 'example.missing'], StarterBuilder::missing($page, $env));

            $page['sections'][] = [
                'type' => 'faq',
                'needs' => 'source:example_rows',
                'label' => ['en' => 'Example rows', 'ru' => 'Строки'],
            ];
            self::assertSame(['example.list', 'example.missing', 'Example rows'], StarterBuilder::missing($page, $env));
            self::assertTrue(StarterBuilder::satisfied('source:example_rows', ['sources' => ['example_rows']]));
        }

        public function test_between_two_modules_the_higher_priority_starter_wins(): void
        {
            $low = sys_get_temp_dir() . '/starter-low-' . getmypid();
            $high = sys_get_temp_dir() . '/starter-high-' . getmypid();
            @mkdir($low);
            @mkdir($high);
            file_put_contents($high . '/cs2.json', json_encode([
                'key' => 'cs2',
                'priority' => 10,
                'label' => 'high',
                'pages' => [],
            ]));
            file_put_contents($low . '/cs2.json', json_encode(['key' => 'cs2', 'label' => 'low', 'pages' => []]));

            try {
                $catalog = new StarterCatalog();
                $catalog->addDirectory($high);
                $catalog->addDirectory($low);

                self::assertSame('high', $catalog->get('cs2')['label'], 'registered first, still wins');
            } finally {
                @unlink($low . '/cs2.json');
                @unlink($high . '/cs2.json');
                @rmdir($low);
                @rmdir($high);
            }
        }

        public function test_a_link_to_a_role_without_a_page_goes_to_the_route_at_its_address(): void
        {
            $page = [
                'role' => 'home',
                'title' => 'x',
                'sections' => [
                    ['type' => 'hero', 'settings' => ['title' => 'a', 'cta_label' => 'b', 'cta_url' => '@rules']],
                    ['type' => 'hero', 'settings' => ['title' => 'a', 'cta_label' => 'b', 'cta_url' => '@nowhere']],
                ],
            ];
            $env = ['slugs' => ['home' => 'home'], 'routed' => ['rules' => 'rules']] + self::env('en');
            $doc = ( new StarterBuilder($this->registry) )->doc($page, $env);

            self::assertSame(['/rules', '/'], array_column(array_column($doc['sections'], 'settings'), 'cta_url'));
        }

        public function test_a_starter_block_keeps_a_declared_variant_only(): void
        {
            $builder = new StarterBuilder($this->registry);
            $page = [
                'role' => 'home',
                'title' => 'x',
                'sections' => [
                    ['type' => 'faq', 'variant' => 'compact', 'settings' => ['title' => 'Q']],
                    ['type' => 'faq', 'variant' => 'nope', 'settings' => ['title' => 'Q']],
                ],
            ];

            $doc = $builder->doc($page, self::env('en'));

            self::assertSame(['compact', 'default'], array_column($doc['sections'], 'variant'));
        }

        public function test_columns_keep_their_children_and_fold_when_the_site_lacks_some(): void
        {
            $page = [
                'role' => 'home',
                'title' => 'x',
                'sections' => [
                    [
                        'type' => 'layout.row',
                        'settings' => ['ratio' => '60-40'],
                        'children' => [
                            ['type' => 'faq', 'settings' => ['title' => 'Left']],
                            [
                                'type' => 'layout.stack',
                                'children' => [
                                    ['type' => 'faq', 'settings' => ['title' => 'Right']],
                                    ['type' => 'example.list', 'needs' => 'block:example.list'],
                                ],
                            ],
                        ],
                    ],
                    [
                        'type' => 'layout.row',
                        'children' => [
                            ['type' => 'faq', 'settings' => ['title' => 'Alone']],
                            ['type' => 'example.list', 'needs' => 'block:example.list'],
                        ],
                    ],
                    [
                        'type' => 'layout.stack',
                        'children' => [['type' => 'example.list', 'needs' => 'block:example.list']],
                    ],
                    ['type' => 'hero', 'layout' => ['align' => 'start'], 'settings' => ['title' => 'Hi']],
                ],
            ];
            $env = ['blocks' => ['faq', 'hero', 'layout.row', 'layout.stack']] + self::env('en');
            $doc = ( new StarterBuilder($this->registry) )->doc($page, $env);
            $sections = $doc['sections'];

            self::assertSame(
                ['layout.row', 'faq', 'hero'],
                array_column($sections, 'type'),
                'a row of one is that one, an empty stack goes',
            );
            self::assertSame('60-40', $sections[0]['settings']['ratio']);
            self::assertSame(['faq', 'layout.stack'], array_column($sections[0]['children'], 'type'));
            self::assertSame(['faq'], array_column($sections[0]['children'][1]['children'], 'type'));
            self::assertSame('Alone', $sections[1]['settings']['title']);
            self::assertSame(['align' => 'start'], $sections[2]['layout']);
            self::assertSame(['example.list'], StarterBuilder::missing($page, $env), 'missing looks inside columns');

            $clean = ( new DocumentNormalizer($this->registry) )->normalize($doc);
            self::assertSame(['layout' => ['align' => 'start']], $clean['sections'][2]['overrides']);
            self::assertCount(2, $clean['sections'][0]['children']);
        }

        public function test_a_server_field_gets_the_first_server_of_the_starters_game(): void
        {
            $starter = [
                'mods' => ['10', '730'],
                'pages' => [[
                    'role' => 'home',
                    'title' => 'x',
                    'sections' => [['type' => 'hero', 'settings' => ['title' => 'Hi', 'server' => '@server']]],
                ]],
            ];
            $builder = new StarterBuilder($this->registry);
            $server = static fn(array $servers): ?string => (
                $builder->pages($starter, ['gameServers' => $servers]
                + self::env('en'))[0]['doc']['sections'][0]['settings']['server'] ?? null
            );

            self::assertSame('7', $server(['730' => 7, '252490' => 3]));
            self::assertSame('2', $server(['10' => 2, '730' => 7]), 'the first game in `mods` wins');
            self::assertNull($server(['252490' => 3]), 'no server of this game: the hero asks nothing');
        }
    }
}
