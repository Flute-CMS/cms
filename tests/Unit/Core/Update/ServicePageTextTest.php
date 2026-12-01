<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update;

use Flute\Tests\Support\FluteTestCase;

final class ServicePageTextTest extends FluteTestCase
{
    protected function setUp(): void
    {
        require_once self::projectPath('bootstrap/service-page.php');
        $_GET = $_COOKIE = [];
        unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);
    }

    protected function tearDown(): void
    {
        $_GET = $_COOKIE = [];
        unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);
    }

    public function test_every_language_has_every_text(): void
    {
        $keys = array_keys(FLUTE_SERVICE_TEXTS['en']);

        foreach (FLUTE_SERVICE_TEXTS as $lang => $texts) {
            self::assertSame($keys, array_keys($texts), $lang);
        }
    }

    public function test_the_language_is_the_query_then_the_site_cookie_then_the_site_then_the_browser(): void
    {
        self::assertSame('en', flute_service_lang());

        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'de-DE,de;q=0.9,uk;q=0.8,ru;q=0.7';
        self::assertSame('uk', flute_service_lang());

        $_COOKIE['current_lang'] = 'ru';
        self::assertSame('ru', flute_service_lang());

        $_GET['lang'] = 'en';
        self::assertSame('en', flute_service_lang());

        $_GET['lang'] = ['ru'];
        $_COOKIE['current_lang'] = 'de';
        self::assertSame('uk', flute_service_lang(), 'an unknown choice falls through to the browser');
    }

    public function test_after_boot_the_site_language_wins_over_the_browser(): void
    {
        $app = \Flute\Core\App::getInstance();
        $lang = new \ReflectionProperty($app, 'lang');
        $before = $lang->isInitialized($app) ? $lang->getValue($app) : null;
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'en-US';

        try {
            $lang->setValue($app, 'uk');
            self::assertSame('uk', flute_service_lang());

            $_COOKIE['current_lang'] = 'ru';
            self::assertSame('ru', flute_service_lang(), 'the visitor\'s own pick still comes first');
        } finally {
            $lang->setValue($app, $before);
        }
    }

    public function test_a_text_takes_its_values_and_falls_back_to_english(): void
    {
        $_COOKIE['current_lang'] = 'ru';

        self::assertSame('Ошибка 500', flute_service_text('fatal_title', ['code' => 500]));
        self::assertSame('no_such_text', flute_service_text('no_such_text'));
        self::assertStringContainsString('<html lang="ru">', flute_service_page('t', ''));
    }
}
