<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Texts {
    // Namespace-local stand-ins: unqualified calls in TextOverrides resolve here first.
    if (!function_exists(__NAMESPACE__ . '\\user')) {
        function user(): object
        {
            return new class {
                public function can(string $permission): bool
                {
                    return ( $GLOBALS['__texts_boss'] ?? false ) && $permission === 'admin.boss';
                }
            };
        }

        function config(string $key): mixed
        {
            return $key === 'lang.available' ? ['en', 'ru'] : null;
        }
    }
}

namespace Flute\Core\Localization {
    // Unit tests have no config(): two languages for LocaleText, the real one wherever it exists.
    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(string $key, mixed $default = null): mixed
        {
            if (function_exists('config')) {
                return \config($key, $default);
            }

            return match ($key) {
                'lang.available' => ['en', 'ru'],
                'lang.locale' => 'en',
                default => $default,
            };
        }
    }
}

namespace Flute\Tests\Unit\Studio\Texts {
    use Flute\Core\Localization\LocaleText;
    use Flute\Core\Modules\Sections\Document\StaleRevisionException;
    use Flute\Core\Modules\Studio\Site\DraftSite;
    use Flute\Core\Modules\Studio\Site\PublishedSite;
    use Flute\Core\Modules\Studio\Site\SiteLayers;
    use Flute\Core\Modules\Studio\Site\SiteView;
    use Flute\Core\Modules\Studio\Texts\TextOverrides;
    use Flute\Core\Modules\Studio\Translate\TextsUnit;
    use Flute\Core\Modules\Translation\Services\TranslationService;
    use Flute\Tests\Support\FluteTestCase;
    use Flute\Tests\Unit\Studio\Site\SiteDatabase;

    final class TextOverridesTest extends FluteTestCase
    {
        private const FILES = [
            'def.search' => 'Search',
            'def.hello' => 'Hello, :name',
            'def.rules' => 'Read <a href="/rules">the rules</a>',
        ];

        private SiteLayers $layers;

        protected function setUp(): void
        {
            parent::setUp();
            $GLOBALS['__texts_boss'] = false;
            $this->layers = new SiteLayers(SiteDatabase::make());
        }

        protected function tearDown(): void
        {
            unset($GLOBALS['__texts_boss']);
            parent::tearDown();
        }

        public function test_set_writes_the_draft_and_reset_removes_the_key(): void
        {
            $texts = $this->texts();

            $revision = $texts->set('ru', 'def.search', 'Найти', 0);
            self::assertSame(['def.search' => 'Найти'], $texts->list('ru'));
            self::assertSame([], $texts->list('en'));

            $texts->reset('ru', 'def.search', $revision);
            self::assertSame([], $texts->list('ru'));
            self::assertSame([], $this->layers->get('texts')['draft']);
        }

        public function test_value_equal_to_the_original_is_a_reset(): void
        {
            $texts = $this->texts();
            $revision = $texts->set('en', 'def.search', 'Find', 0);
            $texts->set('en', 'def.search', 'Search', $revision);

            self::assertSame([], $texts->list('en'));
        }

        public function test_missing_placeholder_is_refused_with_the_list(): void
        {
            $this->expectExceptionObject(new \InvalidArgumentException('missing::name'));
            $this->texts()->set('en', 'def.hello', 'Hello there', 0);
        }

        public function test_unknown_key_and_locale_are_refused(): void
        {
            $texts = $this->texts();

            foreach ([['en', 'def.nope'], ['xx', 'def.search'], ['en', 'no-domain'], ['en', '../x.y']] as [
                $locale,
                $key,
            ]) {
                try {
                    $texts->set($locale, $key, 'x', 0);
                    self::fail("{$locale}/{$key} accepted");
                } catch (\InvalidArgumentException) {
                    self::assertSame([], $this->layers->get('texts')['draft']);
                }
            }
        }

        public function test_raw_html_needs_the_boss_right(): void
        {
            $texts = $this->texts();

            try {
                $texts->set('en', 'def.search', 'Find <img src=x onerror=alert(1)>', 0);
                self::fail('HTML accepted without the right');
            } catch (\InvalidArgumentException $e) {
                self::assertSame('html', $e->getMessage());
            }

            $revision = $texts->set('en', 'def.rules', 'See <a href="/rules">rules</a>', 0);

            $GLOBALS['__texts_boss'] = true;
            $texts->set('en', 'def.search', 'Find <script>go()</script>', $revision);
            self::assertSame('Find <script>go()</script>', $texts->list('en')['def.search']);
        }

        public function test_restore_checks_every_changed_text_like_set_does(): void
        {
            $texts = $this->texts();
            $revision = $texts->set('en', 'def.search', 'Find', 0);
            $revision = $texts->set('en', 'def.hello', 'Hi, :name', $revision);

            $revision = $texts->restore(['en' => ['def.search' => 'Find']], $revision);
            self::assertSame(['def.search' => 'Find'], $texts->list('en'));

            foreach ([
                ['en' => ['def.hello' => 'Hi']],
                ['en' => ['def.search' => 'Find <img src=x onerror=alert(1)>']],
                ['en' => ['def.nope' => 'x']],
            ] as $bad) {
                try {
                    $texts->restore($bad, $revision);
                    self::fail('restored ' . json_encode($bad));
                } catch (\InvalidArgumentException) {
                    self::assertSame(['def.search' => 'Find'], $texts->list('en'));
                }
            }

            self::assertSame($revision + 1, $texts->restore([], $revision));
            self::assertSame([], $texts->list('en'));
        }

        public function test_stale_revision_is_refused(): void
        {
            $texts = $this->texts();
            $texts->set('en', 'def.search', 'Find', 0);

            $this->expectException(StaleRevisionException::class);
            $texts->set('en', 'def.search', 'Seek', 0);
        }

        public function test_visitors_get_the_published_layer_and_editors_the_draft(): void
        {
            $texts = $this->texts();
            $revision = $texts->set('en', 'def.search', 'Find', 0);

            self::assertSame(
                [],
                $this->texts($this->view(new PublishedSite($this->layers, cache: false)))->forLocale('en'),
            );
            self::assertSame(
                ['def.search' => 'Find'],
                $this->texts($this->view(new DraftSite($this->layers)))->forLocale('en'),
            );

            $this->layers->publish('texts', $this->layers->get('texts')['draft'], $revision);

            self::assertSame(
                ['def.search' => 'Find'],
                $this->texts($this->view(new PublishedSite($this->layers, cache: false)))->forLocale('en'),
            );
        }

        public function test_the_translate_unit_skips_a_phrase_rewritten_while_the_model_worked(): void
        {
            $texts = $this->texts();
            $texts->set('en', 'def.search', 'Find', 0);
            $unit = new TextsUnit($texts, 'Phrases');
            $target = array_values(array_diff(LocaleText::locales(), ['en']))[0] ?? null;

            if ($target === null) {
                self::markTestSkipped('one language only');
            }

            self::assertSame(0, $unit->write(['def.search' => [$target => 'X']], ['def.search' => 'Look up']));
            self::assertSame([], $texts->list($target));

            self::assertSame(1, $unit->write(['def.search' => [$target => 'X']], ['def.search' => 'Find']));
            self::assertSame(['def.search' => 'X'], $texts->list($target));
        }

        private function texts(?SiteView $view = null): TextOverrides
        {
            $translations = $this->createMock(TranslationService::class);
            $translations
                ->method('original')
                ->willReturnCallback(static fn(string $key): ?string => self::FILES[$key] ?? null);

            return new TextOverrides($this->layers, $view ?? new SiteView($this->layers), $translations);
        }

        private function view(PublishedSite|DraftSite $site): SiteView
        {
            $view = new SiteView($this->layers);
            ( new \ReflectionProperty(SiteView::class, 'current') )->setValue($view, $site);

            return $view;
        }
    }
}
