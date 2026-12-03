<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Content {
    // Namespace-local stand-in: the unit bootstrap has no container; ContentEditor asks it for the store.
    if (!function_exists(__NAMESPACE__ . '\\app')) {
        function app(?string $id = null): mixed
        {
            return $GLOBALS['__studio_components_app'][$id] ?? null;
        }
    }
}

namespace Flute\Tests\Unit\Studio {
    use Flute\Core\Modules\Sections\Document\SectionDocumentException;
    use Flute\Core\Modules\Sections\Sections\SectionRegistry;
    use Flute\Core\Modules\Studio\Components\ComponentMarkup;
    use Flute\Core\Modules\Studio\Components\ComponentSection;
    use Flute\Core\Modules\Studio\Components\ComponentStore;
    use Flute\Core\Modules\Studio\Content\ContentEditor;
    use Flute\Core\Modules\Studio\Content\EditSurface;
    use Flute\Core\Modules\Studio\Presets\PresetRegistry;
    use Flute\Core\Modules\Studio\Site\LayerJournal;
    use Flute\Core\Modules\Studio\Site\SiteLayers;
    use Flute\Tests\Support\FluteTestCase;
    use Flute\Tests\Unit\Studio\Site\SiteDatabase;

    final class ComponentsTest extends FluteTestCase
    {
        private const CARD = [
            'key' => 'tournament-card',
            'label' => 'Карточка турнира',
            'html' =>
                '<article class="card"><h3>{{title}}</h3>{{#badge}}<span class="badge">{{badge}}</span>{{/badge}}'
                    . '<ul>{{#items}}<li>{{title}}</li>{{/items}}</ul><a class="cta" href="{{link}}">{{button}}</a></article>',
            'css' => '& { border-radius: var(--radius-4); } .badge { color: var(--accent); }',
            'fields' => [
                ['slot' => 'title', 'label' => 'Название', 'default' => 'Кубок сервера'],
                ['slot' => 'badge', 'label' => 'Метка', 'default' => ''],
                ['slot' => 'items', 'label' => 'Этапы', 'default' => [['title' => 'Отбор'], ['title' => 'Финал']]],
                ['slot' => 'link', 'label' => 'Ссылка', 'default' => '/tournaments'],
                ['slot' => 'button', 'label' => 'Кнопка', 'default' => 'Участвовать'],
            ],
        ];

        private SiteLayers $layers;

        private ComponentStore $store;

        protected function setUp(): void
        {
            parent::setUp();

            $this->layers = new SiteLayers(SiteDatabase::make(), new LayerJournal(false));
            $this->store = new ComponentStore($this->layers);
            $GLOBALS['__studio_components_app'] = [ComponentStore::class => $this->store];
        }

        protected function tearDown(): void
        {
            unset($GLOBALS['__studio_components_app']);
            parent::tearDown();
        }

        public function test_markup_keeps_structure_and_strips_every_script_vector(): void
        {
            $clean = ComponentMarkup::clean(
                '<div class="a" onclick="x()" style="color:red"><script>alert(1)</script><style>*{}</style>'
                . '<iframe src="https://evil"></iframe><svg onload="x()"></svg><form><input></form>'
                . '<a href="javascript:alert(1)">j</a><a href="{{link}}" target="_blank">ok</a>'
                . '<img src="https://cdn.example/x.png" onerror="x()" alt="i"><!-- note --><p aria-label="p">{{title}}</p></div>',
            );

            foreach ([
                'script',
                'style',
                'iframe',
                'form',
                'input',
                'onclick',
                'onerror',
                'javascript:',
                'note',
            ] as $needle) {
                self::assertStringNotContainsStringIgnoringCase($needle, $clean);
            }

            self::assertStringContainsString('<div class="a"><svg></svg>', $clean);
            self::assertStringContainsString('href="{{link}}"', $clean);
            self::assertStringContainsString('rel="noopener noreferrer"', $clean);
            self::assertStringContainsString('<img src="https://cdn.example/x.png" alt="i">', $clean);
            self::assertStringContainsString('<p aria-label="p">{{title}}</p>', $clean);
        }

        public function test_markup_over_the_cap_is_refused(): void
        {
            $this->expectException(\InvalidArgumentException::class);

            ComponentMarkup::clean(str_repeat('<p>x</p>', ComponentMarkup::MAX_BYTES));
        }

        public function test_fill_escapes_values_repeats_rows_and_treats_empty_as_false(): void
        {
            $html = ComponentMarkup::fill('<h3>{{title}}</h3>{{#badge}}<b>{{badge}}</b>{{/badge}}<ul>{{#items}}<li>{{title}}</li>{{/items}}</ul>{{nope}}', [
                'title' => '<script>x</script>',
                'badge' => '',
                'items' => [['title' => 'A'], ['title' => 'B"']],
            ]);

            self::assertSame('<h3>&lt;script&gt;x&lt;/script&gt;</h3><ul><li>A</li><li>B&quot;</li></ul>', $html);
        }

        public function test_css_with_an_import_or_a_remote_url_is_refused(): void
        {
            foreach (['@import url(https://x/a.css);', '.a{background:url(https://evil/x.png)}', '.a{'] as $css) {
                try {
                    ComponentStore::definition(['label' => 'X', 'html' => '<p>x</p>', 'css' => $css]);
                    self::fail('accepted: ' . $css);
                } catch (\InvalidArgumentException $e) {
                    self::assertStringStartsWith('css:', $e->getMessage());
                }
            }
        }

        public function test_an_unknown_slot_or_a_bad_default_is_refused(): void
        {
            foreach ([[['slot' => 'onclick']], [['slot' => 'link', 'default' => 'javascript:alert(1)']]] as $fields) {
                try {
                    ComponentStore::definition(['label' => 'X', 'html' => '<p>x</p>', 'fields' => $fields]);
                    self::fail('accepted: ' . json_encode($fields));
                } catch (\InvalidArgumentException $e) {
                    self::assertStringStartsWith('fields:', $e->getMessage());
                }
            }
        }

        public function test_save_writes_the_draft_only_and_moves_the_layer_revision(): void
        {
            $saved = $this->store->save(self::CARD);

            self::assertSame(['key' => 'tournament-card', 'before' => 0, 'after' => 1], $saved);
            self::assertSame(['tournament-card'], array_keys($this->store->drafts()));
            self::assertNull($this->layers->get(ComponentStore::LAYER)['published']);
            self::assertSame(['components'], $this->layers->dirty());

            $again = $this->store->save(['label' => 'Новое имя'] + self::CARD);

            self::assertSame(2, $again['after']);
            self::assertSame('Новое имя', $this->store->drafts()['tournament-card']['label']);
        }

        public function test_render_scopes_the_css_and_fills_the_block_settings(): void
        {
            $this->store->save(self::CARD);
            $settings = (array) $this->store->settings('tournament-card');
            $html = $this->store->render(['badge' => 'LIVE'] + $settings, $this->store->drafts());

            self::assertStringContainsString(
                '[data-studio-component="tournament-card"]{ border-radius: var(--radius-4); }',
                $html,
            );
            self::assertStringContainsString('[data-studio-component="tournament-card"] .badge{', $html);
            self::assertStringContainsString('<h3>Кубок сервера</h3><span class="badge">LIVE</span>', $html);
            self::assertStringContainsString('<li>Отбор</li><li>Финал</li>', $html);
            self::assertStringContainsString('href="/tournaments">Участвовать</a>', $html);
            self::assertSame('', $this->store->render(['component' => 'missing'], $this->store->drafts()));

            $bare = [
                'x' => [
                    'label' => 'X',
                    'html' => '<p>a</p><img src="{{image}}" alt="">',
                    'css' => '',
                    'fields' => [],
                ],
            ];
            self::assertStringNotContainsString('<img', $this->store->render([
                'component' => 'x',
                'image' => '',
            ], $bare));
        }

        public function test_a_saved_component_is_added_like_a_block_with_its_defaults(): void
        {
            $this->store->save(self::CARD);
            $registry = new SectionRegistry();
            $registry->register(ComponentSection::class);
            $editor = new ContentEditor(
                $registry,
                new PresetRegistry([sys_get_temp_dir() . '/none'], sys_get_temp_dir() . '/none'),
            );
            $surface = new class implements EditSurface {
                public array $doc = ['sections' => []];

                public int $rev = 0;

                public function id(): int
                {
                    return 1;
                }

                public function zone(): string
                {
                    return '';
                }

                public function name(): string
                {
                    return 'Smoke';
                }

                public function revision(): int
                {
                    return $this->rev;
                }

                public function draft(): array
                {
                    return $this->doc;
                }

                public function published(): array
                {
                    return [];
                }

                public function isPublished(): bool
                {
                    return false;
                }

                public function saveDraft(array $doc, int $revision): int
                {
                    $this->doc = $doc;

                    return ++$this->rev;
                }

                public function publishDraft(int $revision): int
                {
                    return $revision;
                }

                public function discardDraft(int $revision): int
                {
                    return $revision;
                }

                public function reload(): ?EditSurface
                {
                    return $this;
                }
            };

            $editor->apply($surface, 'add', ['type' => ComponentSection::KEY, 'preset' => 'tournament-card'], 0);
            $node = $surface->doc['sections'][0];

            self::assertSame(ComponentSection::KEY, $node['type']);
            self::assertSame('tournament-card', $node['settings']['component']);
            self::assertSame('Кубок сервера', $node['settings']['title']);

            $this->expectException(SectionDocumentException::class);
            $editor->apply($surface, 'add', ['type' => ComponentSection::KEY, 'preset' => 'nope'], 1);
        }
    }
}
