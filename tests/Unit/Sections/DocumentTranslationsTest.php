<?php

declare(strict_types = 1);

namespace Flute\Core\Localization {
    require_once dirname(__DIR__, 2) . '/Support/localization_config_stub.php';

    if (!function_exists(__NAMESPACE__ . '\\app')) {
        function app(): object
        {
            return new class {
                public function getLang(): string
                {
                    return $GLOBALS['__lt_lang'];
                }
            };
        }
    }
}

namespace Flute\Tests\Unit\Sections {
    use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
    use Flute\Core\Modules\Sections\Document\DocumentTranslations;
    use Flute\Core\Modules\Sections\Document\DraftOps;
    use Flute\Core\Modules\Sections\Document\PageSeo;
    use Flute\Core\Modules\Sections\Sections\Catalog\FaqSection;
    use Flute\Core\Modules\Sections\Sections\Catalog\HeroSection;
    use Flute\Core\Modules\Sections\Sections\Catalog\HtmlSection;
    use Flute\Core\Modules\Sections\Sections\Catalog\RichTextSection;
    use Flute\Core\Modules\Sections\Sections\SectionContext;
    use Flute\Core\Modules\Sections\Sections\SectionRegistry;
    use Flute\Tests\Support\FluteTestCase;

    /** Other languages of a document ride with the draft, are cleaned like their fields, and render per visitor. */
    final class DocumentTranslationsTest extends FluteTestCase
    {
        private SectionRegistry $registry;

        protected function setUp(): void
        {
            $GLOBALS['__lt_config'] = ['lang.locale' => 'ru', 'lang.available' => ['ru', 'en', 'de']];
            $GLOBALS['__lt_lang'] = 'ru';
            DocumentTranslations::force(null);
            $this->registry = new SectionRegistry();
            $this->registry->register(HeroSection::class);
            $this->registry->register(FaqSection::class);
            $this->registry->register(RichTextSection::class);
        }

        private function doc(array $i18n = []): array
        {
            return (
                [
                    'version' => 3,
                    'meta' => ['title' => 'Главная', 'slug' => 'home', 'seo' => ['description' => 'Описание']],
                    'sections' => [
                        [
                            'id' => 'hero',
                            'type' => 'hero',
                            'settings' => [
                                'title' => 'Заходи',
                                'subtitle' => '',
                                'cta_label' => 'Играть',
                                'cta_url' => '/servers',
                            ],
                        ],
                        [
                            'id' => 'faq',
                            'type' => 'faq',
                            'settings' => [
                                'title' => 'Вопросы',
                                'open_first' => '1',
                                'items' => [
                                    ['question' => 'Как зайти?', 'answer' => 'Через консоль.'],
                                ],
                            ],
                        ],
                        ['id' => 'text', 'type' => 'rich-text', 'settings' => ['content' => '<p>Правила</p>']],
                    ],
                ] + ( $i18n === [] ? [] : ['i18n' => $i18n] )
            );
        }

        public function test_texts_list_every_text_field_with_repeater_rows_and_meta(): void
        {
            $texts = DocumentTranslations::texts($this->doc(), $this->registry);

            self::assertSame(
                [
                    '@meta:title',
                    '@meta:seo.description',
                    'hero:title',
                    'hero:cta_label',
                    'faq:title',
                    'faq:items.0.question',
                    'faq:items.0.answer',
                    'text:content',
                ],
                array_keys($texts),
            );
            self::assertSame('html', $texts['text:content']['format']);
            self::assertSame('faq', $texts['faq:items.0.answer']['node']);
        }

        public function test_localize_lays_the_overlay_over_its_fields_and_drops_it(): void
        {
            $doc = $this->doc([
                'en' => [
                    'hero:title' => ['t' => 'Join', 'h' => 'x'],
                    'faq:items.0.answer' => ['t' => 'Through the console.', 'h' => 'x'],
                    '@meta:title' => ['t' => 'Home', 'h' => 'x'],
                    'gone:title' => ['t' => 'Nobody', 'h' => 'x'],
                ],
            ]);

            $en = DocumentTranslations::localize($doc, 'en');
            self::assertSame('Join', $en['sections'][0]['settings']['title']);
            self::assertSame('Through the console.', $en['sections'][1]['settings']['items'][0]['answer']);
            self::assertSame('Home', $en['meta']['title']);
            self::assertArrayNotHasKey('i18n', $en);

            $ru = DocumentTranslations::localize($doc, 'ru');
            self::assertSame('Заходи', $ru['sections'][0]['settings']['title']);
            self::assertArrayNotHasKey('i18n', $ru);
        }

        public function test_the_editor_sees_the_source_unless_a_review_forces_a_language(): void
        {
            $preview = new SectionContext(SectionContext::MODE_PREVIEW);
            $public = new SectionContext(SectionContext::MODE_PUBLIC);
            $GLOBALS['__lt_lang'] = 'en';

            self::assertNull(DocumentTranslations::localeFor($preview));
            self::assertSame('en', DocumentTranslations::localeFor($public));

            DocumentTranslations::force('de');
            self::assertSame('de', DocumentTranslations::localeFor($preview));
            DocumentTranslations::force(null);
        }

        public function test_normalizer_keeps_clean_entries_and_drops_the_rest(): void
        {
            $clean = ( new DocumentNormalizer($this->registry) )->normalize($this->doc([
                'en' => [
                    'hero:title' => ['t' => 'Join', 'h' => 'abcd1234', 'ai' => 1],
                    'text:content' => ['t' => '<p>Rules</p><script>alert(1)</script>', 'h' => 'x'],
                    'hero:cta_url' => ['t' => 'javascript:alert(1)', 'h' => 'x'],
                    'hero:nope' => ['t' => 'x', 'h' => 'x'],
                    'faq:items.0.question' => ['t' => '', 'h' => 'x'],
                ],
                'fr' => ['hero:title' => ['t' => 'Rejoins', 'h' => 'x']],
            ]));

            self::assertSame(['en'], array_keys($clean['i18n']));
            self::assertSame(['hero:title', 'text:content'], array_keys($clean['i18n']['en']));
            self::assertSame(['t' => 'Join', 'h' => 'abcd1234', 'ai' => 1], $clean['i18n']['en']['hero:title']);
            self::assertStringNotContainsString('<script', $clean['i18n']['en']['text:content']['t']);
        }

        public function test_an_untranslated_document_keeps_its_shape(): void
        {
            $clean = ( new DocumentNormalizer($this->registry) )->normalize($this->doc());

            self::assertArrayNotHasKey('i18n', $clean);
            self::assertSame(['description' => 'Описание'], $clean['meta']['seo']);
        }

        public function test_state_and_stamp_follow_the_source_text(): void
        {
            $doc = DocumentTranslations::stamp($this->doc([
                'en' => ['hero:title' => [
                    't' => 'Join',
                    'h' => '',
                    'ai' => 1,
                ]],
            ]), $this->registry);
            $entry = $doc['i18n']['en']['hero:title'];

            self::assertSame(DocumentTranslations::hash('Заходи'), $entry['h']);
            self::assertSame('ai', DocumentTranslations::state($entry, 'Заходи'));
            self::assertSame('stale', DocumentTranslations::state($entry, 'Заходи сейчас'));
            self::assertSame('ok', DocumentTranslations::state(['t' => 'Join', 'h' => $entry['h']], 'Заходи'));
        }

        public function test_search_languages_require_a_complete_current_translation(): void
        {
            $doc = $this->doc();
            self::assertSame(['ru'], PageSeo::languages($doc, $this->registry, 'en')['locales']);
            $doc['i18n']['de']['@meta:title'] = ['t' => 'Startseite', 'h' => DocumentTranslations::hash('Главная')];
            foreach (DocumentTranslations::texts($doc, $this->registry) as $key => $row) {
                $doc['i18n']['en'][$key] = ['t' => 'English ' . $key, 'h' => DocumentTranslations::hash($row['text'])];
            }
            self::assertSame(['ru', 'en'], PageSeo::languages($doc, $this->registry, 'en')['locales']);
            $doc['i18n']['en']['faq:items.0.answer']['h'] = 'old';
            self::assertSame(['ru'], PageSeo::languages($doc, $this->registry, 'en')['locales']);
            self::assertSame('en', PageSeo::languages($doc, $this->registry, 'en')['content']);
            self::assertSame('ru', PageSeo::languages($doc, $this->registry, 'de')['content']);
            unset($doc['i18n']['en']['faq:items.0.answer']);
            self::assertSame(['ru'], PageSeo::languages($doc, $this->registry, 'en')['locales']);
            $GLOBALS['__lt_config']['lang.locale'] = 'en';
            self::assertSame(['ru'], PageSeo::languages($doc, $this->registry, 'en')['locales']);
        }

        public function test_description_prefers_authored_copy_then_the_rendered_hero(): void
        {
            $hero = '<p class="fs-head__subtitle fs-hero__subtitle" data-fs-slot="text"> Игры &amp;   турниры </p>';
            self::assertSame('Вручную', PageSeo::description(' Вручную ', $hero));
            self::assertSame('Игры & турниры', PageSeo::description('', $hero));
            self::assertSame('', PageSeo::description('', '<p>Private</p>'));
            self::assertSame('', PageSeo::description('', str_replace('fs-hero', 'fs-faq', $hero)));
        }

        public function test_page_seo_keeps_only_valid_values(): void
        {
            self::assertSame(
                ['description' => 'd'],
                PageSeo::clean(['description' => 'd', 'noindex' => '0', 'image' => 'https://evil/x.png']),
            );
            self::assertSame(
                ['description' => '', 'title' => 'T', 'noindex' => true, 'image' => 'assets/uploads/og.jpg'],
                PageSeo::clean(['title' => '<b>T</b>', 'noindex' => '1', 'image' => 'assets/uploads/og.jpg']),
            );
            self::assertArrayNotHasKey('image', PageSeo::clean(['image' => 'assets/../config/x.png']));
        }

        public function test_meta_update_merges_seo_so_panels_do_not_reset_each_other(): void
        {
            $doc = [
                'meta' => [
                    'title' => 'A',
                    'slug' => 'a',
                    'seo' => ['description' => 'd', 'title' => 'S', 'noindex' => true],
                ],
            ];

            $settings = DraftOps::updateMeta($doc, ['title' => 'B', 'slug' => 'a', 'seo' => ['description' => 'new']]);
            self::assertSame(['description' => 'new', 'title' => 'S', 'noindex' => true], $settings['meta']['seo']);

            $seo = DraftOps::updateMeta($doc, ['seo' => ['description' => 'd', 'title' => '', 'noindex' => false]]);
            self::assertSame(['description' => 'd', 'title' => '', 'noindex' => false], $seo['meta']['seo']);
        }

        public function test_html_block_code_is_never_a_translatable_text(): void
        {
            $this->registry->register(HtmlSection::class);
            $doc = $this->doc(['en' => ['code:code' => ['t' => '<script>alert(1)</script>', 'h' => 'x']]]);
            $doc['sections'][] = ['id' => 'code', 'type' => 'ui.html', 'settings' => ['code' => '<b>ok</b>']];

            self::assertArrayNotHasKey('code:code', DocumentTranslations::texts($doc, $this->registry));
            $clean = ( new DocumentNormalizer($this->registry) )->normalize($doc);
            self::assertArrayNotHasKey('i18n', $clean);

            $en = DocumentTranslations::localize($doc, 'en', $this->registry);
            self::assertSame('<b>ok</b>', $en['sections'][3]['settings']['code']);
        }
    }
}
