<?php

declare(strict_types = 1);

namespace Flute\Core\Localization {
    require_once dirname(__DIR__, 3) . '/Support/localization_config_stub.php';
    $GLOBALS['__lt_config'] = [];
    $GLOBALS['__lt_lang'] = 'en';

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

    if (!function_exists(__NAMESPACE__ . '\\asset')) {
        function asset(string $path): string
        {
            return '/' . $path;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $replace = [], ?string $locale = null): string
        {
            return ['def.home' => ['en' => 'Home', 'ru' => 'Главная']][$key][$locale] ?? $key;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\translation')) {
        function translation(): object
        {
            return new class {
                public function has(string $key, string $locale): bool
                {
                    return __($key, [], $locale) !== $key;
                }
            };
        }
    }
}

namespace Flute\Tests\Unit\Core\Localization {
    use Flute\Core\Localization\LocaleText;
    use PHPUnit\Framework\TestCase;

    /** Admin texts per language: saving one language never wipes another, config never changes type. */
    final class LocaleTextTest extends TestCase
    {
        protected function setUp(): void
        {
            $GLOBALS['__lt_config'] = ['lang.locale' => 'en', 'lang.available' => ['en', 'ru', 'de']];
            $GLOBALS['__lt_lang'] = 'en';
        }

        public function test_locales_put_the_default_first(): void
        {
            $GLOBALS['__lt_config']['lang.locale'] = 'ru';

            self::assertSame(['ru', 'en', 'de'], LocaleText::locales());
        }

        public function test_posting_one_language_keeps_the_others(): void
        {
            $stored = '{"en":"Rules","ru":"Правила","de":"Regeln"}';

            $map = LocaleText::merge($stored, ['ru' => 'Правила сервера']);

            self::assertSame(['en' => 'Rules', 'ru' => 'Правила сервера', 'de' => 'Regeln'], $map);
        }

        public function test_a_plain_post_updates_only_the_default_language(): void
        {
            $map = LocaleText::merge('{"en":"Rules","ru":"Правила"}', 'Server rules');

            self::assertSame(['en' => 'Server rules', 'ru' => 'Правила'], $map);
        }

        public function test_an_emptied_language_is_removed_and_junk_keys_are_ignored(): void
        {
            $map = LocaleText::merge('{"en":"Rules","ru":"Правила"}', [
                'ru' => '  ',
                '<x>' => 'evil',
                'en' => ['nested'],
            ]);

            self::assertSame([], array_diff_key($map, ['en' => 1]));
            self::assertArrayNotHasKey('<x>', $map);
            self::assertArrayNotHasKey('ru', $map);
        }

        public function test_an_emptied_rich_editor_counts_as_no_text(): void
        {
            self::assertSame(['en' => '<p>Hi</p>'], LocaleText::merge('<p>Hi</p>', ['ru' => '<p></p>']));
            self::assertSame([], LocaleText::toMap('<p> </p>'));
            self::assertSame(['en' => '<p><img src="a.png"></p>'], LocaleText::toMap('<p><img src="a.png"></p>'));
        }

        public function test_encode_keeps_single_language_values_plain(): void
        {
            self::assertSame('Rules', LocaleText::encode(['en' => 'Rules', 'ru' => '']));
            self::assertSame('{"en":"Rules","ru":"Правила"}', LocaleText::encode(['en' => 'Rules', 'ru' => 'Правила']));
            self::assertSame('{"ru":"Правила"}', LocaleText::encode(['ru' => 'Правила']));
            self::assertSame('', LocaleText::encode([]));
        }

        public function test_legacy_translation_keys_expand_per_language(): void
        {
            self::assertSame(['en' => 'Home', 'ru' => 'Главная'], LocaleText::toMap('def.home'));
            self::assertSame(['en' => 'example.com'], LocaleText::toMap('example.com'));
        }

        public function test_pick_falls_back_on_missing_or_empty_languages(): void
        {
            $map = ['en' => 'Rules', 'ru' => '', 'de' => 'Regeln'];

            self::assertSame('Regeln', LocaleText::pick($map, 'de'));
            self::assertSame('Rules', LocaleText::pick($map, 'ru'));
            self::assertSame('Regeln', LocaleText::pick(['de' => 'Regeln'], 'ru'));
        }

        public function test_pick_without_the_default_follows_the_site_language_order(): void
        {
            // Saved order puts a stray language first; ru comes before de on the site.
            $map = ['uk' => 'test', 'de' => 'Server', 'ru' => 'Серверы'];

            self::assertSame('Серверы', LocaleText::pick($map, 'en'));
        }

        public function test_config_translations_live_beside_a_plain_default(): void
        {
            $GLOBALS['__lt_config']['app.name'] = 'Old name';
            $GLOBALS['__lt_config']['app.i18n.name'] = ['de' => 'Alter Name'];

            $map = LocaleText::merge(LocaleText::configMap('app.name'), ['en' => 'My server', 'ru' => 'Мой сервер']);
            LocaleText::configStore('app.name', $map);

            self::assertSame('My server', $GLOBALS['__lt_config']['app.name']);
            self::assertEquals(['ru' => 'Мой сервер', 'de' => 'Alter Name'], $GLOBALS['__lt_config']['app.i18n.name']);

            $GLOBALS['__lt_config']['app.i18n.name.ru'] = 'Мой сервер';
            self::assertSame('Мой сервер', LocaleText::configText('app.name', 'ru'));
            self::assertSame('My server', LocaleText::configText('app.name', 'de-missing'));
            self::assertSame('My server', LocaleText::configText('app.name', 'en'));
        }

        public function test_single_language_config_grows_no_side_car(): void
        {
            LocaleText::configStore('app.description', ['en' => 'Servers']);

            self::assertSame('Servers', $GLOBALS['__lt_config']['app.description']);
            self::assertArrayNotHasKey('app.i18n.description', $GLOBALS['__lt_config']);
        }

        public function test_clearing_a_language_drops_it_from_the_side_car(): void
        {
            $GLOBALS['__lt_config']['app.name'] = 'Site';
            $GLOBALS['__lt_config']['app.i18n.name'] = ['ru' => 'Сайт', 'de' => 'Seite'];

            LocaleText::configStore('app.name', LocaleText::merge(LocaleText::configMap('app.name'), ['ru' => '']));

            self::assertSame(['de' => 'Seite'], $GLOBALS['__lt_config']['app.i18n.name']);
        }

        public function test_an_empty_default_keeps_the_config_key_a_string(): void
        {
            LocaleText::configStore('app.copyright', ['ru' => 'Все права']);

            self::assertSame('', $GLOBALS['__lt_config']['app.copyright']);
            self::assertSame(['ru' => 'Все права'], $GLOBALS['__lt_config']['app.i18n.copyright']);
        }

        /** @return iterable<string, array{string, string, bool}> */
        public static function scripts(): iterable
        {
            yield 'Cyrillic in English' => ['Все серверы', 'en', true];
            yield 'Cyrillic with a brand in English' => ['Привилегии VIP', 'en', true];
            yield 'English in English' => ['All servers', 'en', false];
            yield 'Russian prose around Latin names' => ['VIP, Premium и Legend со скидками', 'en', true];
            yield 'capitalised Russian name in English' => ['Server Москва #1', 'en', false];
            yield 'regional English' => ['Серверы', 'en-US', true];
            yield 'Latin prose in Russian' => ['All servers', 'ru', true];
            yield 'brand name in Russian' => ['Discord', 'ru', false];
            yield 'capitalised game in Russian' => ['Counter-Strike 2', 'ru', false];
            yield 'Russian with a brand' => ['Скачать Counter-Strike 2', 'ru', false];
            yield 'short token' => ['OK', 'ru', false];
            yield 'placeholders and a link only' => ['{name} https://example.com/rules :count', 'ru', false];
            yield 'markup is ignored' => ['<p>Правила <a href="https://x.test">сервера</a></p>', 'ru', false];
            yield 'Cyrillic in German' => ['Правила', 'de', true];
            yield 'Greek in Russian' => ['Κανόνες', 'ru', true];
            yield 'unknown script never judged' => ['Правила', 'sr', false];
            yield 'Japanese' => ['サーバー一覧', 'ja', false];
            yield 'two Cyrillic letters are too few' => ['Да', 'en', false];
            yield 'three are enough' => ['Топ', 'en', true];
            yield 'e-mail and mustache placeholder only' => ['admin@example.com {{ user.name }}', 'ru', false];
            yield 'uppercase abbreviation in Russian' => ['VIP', 'ru', false];
            yield 'Latin brand sentence in Russian' => ['Join our Discord server', 'ru', true];
            yield 'Latin code with digits in Russian' => ['QA r4', 'ru', false];
        }

        /** @return iterable<string, array{string, ?string}> */
        public static function guesses(): iterable
        {
            yield 'Russian in the English cell' => ['Все серверы', 'ru'];
            yield 'English in the Russian cell' => ['All servers', 'en'];
            yield 'a brand fits both' => ['Discord', null];
            yield 'a short token fits both' => ['OK', null];
            yield 'a script of no site language' => ['Κανόνες', null];
        }

        #[\PHPUnit\Framework\Attributes\DataProvider('guesses')]
        public function test_script_locale_names_the_one_site_language_a_text_is_in(string $text, ?string $locale): void
        {
            self::assertSame($locale, LocaleText::scriptLocale($text, ['en', 'ru']));
        }

        public function test_cyrillic_languages_are_told_apart_by_their_own_letters(): void
        {
            $site = ['en', 'ru', 'uk', 'de'];

            self::assertSame('ru', LocaleText::scriptLocale('Серверы', $site));
            self::assertSame('uk', LocaleText::scriptLocale('Сервери та їхні карти', $site));
            self::assertNull(LocaleText::scriptLocale('Магазин', $site));
        }

        public function test_two_latin_languages_are_never_guessed(): void
        {
            self::assertNull(LocaleText::scriptLocale('All servers', ['en', 'de', 'ru']));
        }

        public function test_a_language_whose_code_is_also_a_country_shows_its_own_flag(): void
        {
            self::assertStringContainsString('assets/img/langs/se.svg', (string) LocaleText::flag('sv'));
            self::assertStringContainsString('assets/img/langs/cz.svg', (string) LocaleText::flag('cs'));
        }

        #[\PHPUnit\Framework\Attributes\DataProvider('scripts')]
        public function test_foreign_script(string $text, string $locale, bool $foreign): void
        {
            self::assertSame($foreign, LocaleText::foreignScript($text, $locale));
        }
    }
}
