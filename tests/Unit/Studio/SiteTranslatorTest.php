<?php

declare(strict_types = 1);

namespace Flute\Core\Localization {
    require_once dirname(__DIR__, 2) . '/Support/localization_config_stub.php';
}

namespace Flute\Tests\Unit\Studio {
    use Flute\Core\Localization\Contracts\TranslatableSource;
    use Flute\Core\Localization\TranslatableText;
    use Flute\Core\Modules\Sections\Document\DocumentTranslations;
    use Flute\Core\Modules\Sections\Sections\Catalog\FaqSection;
    use Flute\Core\Modules\Sections\Sections\Catalog\HeroSection;
    use Flute\Core\Modules\Sections\Sections\SectionRegistry;
    use Flute\Core\Modules\Studio\Translate\DocumentUnit;
    use Flute\Core\Modules\Studio\Translate\SiteTranslator;
    use Flute\Core\Modules\Studio\Translate\SourceUnit;
    use Flute\Tests\Support\FluteTestCase;

    /** «Перевести сайт»: batches stay small, only what is missing is asked, results land where they belong. */
    final class SiteTranslatorTest extends FluteTestCase
    {
        private SectionRegistry $registry;

        /** @var array{doc: array, revision: int} */
        private array $stored;

        protected function setUp(): void
        {
            $GLOBALS['__lt_config'] = ['lang.locale' => 'en', 'lang.available' => ['en', 'ru', 'de']];
            $this->registry = new SectionRegistry();
            $this->registry->register(HeroSection::class);
            $this->registry->register(FaqSection::class);
            $this->stored = [
                'revision' => 7,
                'doc' => [
                    'meta' => ['title' => 'Главная', 'seo' => ['description' => '']],
                    'sections' => [
                        [
                            'id' => 'hero',
                            'type' => 'hero',
                            'settings' => ['title' => 'Заходи на сервер', 'cta_label' => 'Играть'],
                        ],
                        [
                            'id' => 'faq',
                            'type' => 'faq',
                            'settings' => [
                                'title' => 'Вопросы',
                                'items' => [['question' => 'Как?', 'answer' => 'Так.']],
                            ],
                        ],
                    ],
                ],
            ];
        }

        private function unit(): DocumentUnit
        {
            return new DocumentUnit(
                'page:3',
                'Главная',
                fn(): array => $this->stored,
                function (array $doc, int $revision): int {
                    self::assertSame($this->stored['revision'], $revision, 'CAS against the revision it read');
                    $this->stored = ['doc' => $doc, 'revision' => $revision + 1];

                    return $revision + 1;
                },
                $this->registry,
            );
        }

        public function test_batches_respect_item_and_size_limits(): void
        {
            $items = [];
            for ($i = 0; $i < 50; $i++) {
                $items[] = [
                    'key' => "k{$i}",
                    'text' => str_repeat('a', 100),
                    'format' => 'text',
                    'source' => 'ru',
                    'targets' => ['en', 'de'],
                ];
            }

            self::assertCount(SiteTranslator::BATCH_ITEMS, SiteTranslator::batch($items));

            $big = [
                [
                    'key' => 'huge',
                    'text' => str_repeat('b', 9000),
                    'format' => 'text',
                    'source' => 'ru',
                    'targets' => ['en'],
                ],
                ...$items,
            ];
            self::assertSame(
                ['huge'],
                array_column(SiteTranslator::batch($big), 'key'),
                'one oversized text still goes alone',
            );

            $mixed = SiteTranslator::bySource([$items[0], ['source' => 'en'] + $items[1], $items[2]]);
            self::assertSame(['ru', 'en'], array_keys($mixed));
            self::assertSame(['k0', 'k2'], array_column($mixed['ru'], 'key'));
            self::assertSame(['key', 'text', 'format', 'targets'], array_keys($mixed['ru'][0]));
        }

        public function test_the_document_source_language_is_read_from_its_script(): void
        {
            $missing = $this->unit()->missing(['en', 'ru', 'de']);

            self::assertSame('ru', $missing[0]['source']);
            self::assertSame(['en', 'de'], $missing[0]['targets'], 'never into its own language');
            self::assertCount(6, $missing);
        }

        public function test_written_translations_are_marked_ai_and_not_asked_again(): void
        {
            $unit = $this->unit();
            $written = $unit->write([
                'hero:title' => ['en' => 'Join the server', 'de' => 'Tritt bei'],
                'gone:title' => ['en' => 'x'],
            ], ['hero:title' => 'Заходи на сервер']);

            self::assertSame(2, $written);
            self::assertSame(8, $this->stored['revision']);
            self::assertSame(1, $this->stored['doc']['i18n']['en']['hero:title']['ai']);
            self::assertNotContains('hero:title', array_column($unit->missing(['en', 'de']), 'key'));

            // The source changed meanwhile: the translation is stale and asked again.
            $this->stored['doc']['sections'][0]['settings']['title'] = 'Заходи скорее';
            self::assertContains('hero:title', array_column($unit->missing(['en']), 'key'));
        }

        public function test_a_translation_of_an_outdated_source_is_dropped(): void
        {
            self::assertSame(0, $this->unit()->write(['hero:title' => ['en' => 'Join']], [
                'hero:title' => 'Старый текст',
            ]));
            self::assertSame(7, $this->stored['revision'], 'nothing written');
        }

        public function test_review_and_accept(): void
        {
            $unit = $this->unit();
            $unit->write(['hero:title' => ['en' => 'Join'], 'hero:cta_label' => ['en' => 'Play']], [
                'hero:title' => 'Заходи на сервер',
                'hero:cta_label' => 'Играть',
            ]);

            $states = array_column($unit->review('en'), 'state', 'key');
            self::assertSame('ai', $states['hero:title']);
            self::assertSame('missing', $states['faq:title']);

            $unit->accept('en', 'hero:title', 'Join us');
            $entry = $this->stored['doc']['i18n']['en']['hero:title'];
            self::assertSame(['t' => 'Join us', 'h' => DocumentTranslations::hash('Заходи на сервер')], $entry);

            $unit->accept('en', null, null);
            self::assertArrayNotHasKey('ai', $this->stored['doc']['i18n']['en']['hero:cta_label']);
            self::assertNull($unit->accept('en', 'faq:title', null), 'nothing to accept without a translation');
        }

        public function test_admin_texts_fill_only_empty_or_wrong_script_languages(): void
        {
            $source = new class implements TranslatableSource {
                public array $written = [];

                public function key(): string
                {
                    return 'navbar';
                }

                public function label(): string
                {
                    return 'Menu';
                }

                public function permission(): string
                {
                    return 'admin.navigation';
                }

                public function texts(): iterable
                {
                    yield new TranslatableText('1', 'Home', '{"en":"Home","ru":"Главная"}');
                    yield new TranslatableText('2', 'Servers', 'Серверы');
                    yield new TranslatableText('3', 'Shop', '{"en":"Shop","de":"Laden"}');
                }

                public function write(string $id, array $map): void
                {
                    $this->written[$id] = $map;
                }
            };
            $unit = new SourceUnit($source);
            $missing = array_column($unit->missing(['en', 'ru', 'de']), null, 'key');

            self::assertSame(['de'], $missing['1']['targets']);
            self::assertSame('ru', $missing['2']['source'], 'Russian typed into the default slot is read as Russian');
            self::assertSame(['en', 'de'], $missing['2']['targets']);
            self::assertSame(['ru'], $missing['3']['targets'], 'a language someone wrote is never touched');

            $unit->write(['2' => ['en' => 'Servers', 'de' => 'Server']], []);
            self::assertSame(['en' => 'Servers', 'ru' => 'Серверы', 'de' => 'Server'], $source->written['2']);
        }
    }
}
