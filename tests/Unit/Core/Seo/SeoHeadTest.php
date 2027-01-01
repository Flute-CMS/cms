<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Seo;

use Flute\Core\Seo\SeoHead;
use PHPUnit\Framework\TestCase;

final class SeoHeadTest extends TestCase
{
    private const BASE = 'https://example.test';

    public function test_excerpt_keeps_words_apart_and_decodes_entities_once(): void
    {
        self::assertSame('A & B Следующий', SeoHead::excerpt('<p>A &amp; B</p><p>Следующий</p>'));
        self::assertSame('VIP!', SeoHead::excerpt('<strong>VIP</strong>!'));
        self::assertSame('Коротко', SeoHead::excerpt('Коротко', 'Запасной'));
        self::assertSame('Запасной', SeoHead::excerpt('<br>', 'Запасной'));
        self::assertSame(160, mb_strlen(SeoHead::excerpt(str_repeat('ы', 170))));
    }

    public function test_title_gets_the_site_name_once(): void
    {
        self::assertSame('News — Arena', SeoHead::title(' News ', 'Arena', ':title — :site'));
        self::assertSame('Arena', SeoHead::title('', 'Arena', ':title — :site'));
        self::assertSame('arena', SeoHead::title('arena', 'Arena', ':title — :site'));
        self::assertSame('Join Arena today', SeoHead::title('Join Arena today', 'Arena', ':title — :site'));
        self::assertSame('News', SeoHead::title('News', 'Arena', ''));
        self::assertSame('News', SeoHead::title('News', 'Arena', 'Arena'));
        self::assertSame('Arena | News', SeoHead::title('News', 'Arena', ':site | :title'));
    }

    public function test_an_exact_title_skips_the_template(): void
    {
        self::assertSame('Buy VIP cheap', SeoHead::title(' Buy VIP cheap ', 'Arena', ':title — :site', exact: true));
        self::assertSame('Arena', SeoHead::title('', 'Arena', ':title — :site', exact: true));
    }

    public function test_canonical_keeps_only_the_page_number_and_language(): void
    {
        $query = ['page' => '2', 'sort' => 'new', 'utm_source' => 'x', 'lang' => 'ru', '_' => '1'];

        self::assertSame(self::BASE . '/news?page=2&lang=ru', SeoHead::canonical(
            self::BASE . '/',
            '/news',
            $query,
            ['en', 'ru'],
        ));
        self::assertSame(self::BASE . '/news', SeoHead::canonical(
            self::BASE,
            '/news',
            ['page' => '1', 'lang' => 'xx'],
            ['en', 'ru'],
        ));
        self::assertSame(self::BASE . '/news', SeoHead::canonical(
            self::BASE,
            '/news',
            ['page' => ['2'], 'lang' => ['ru']],
            ['en', 'ru'],
        ));
        self::assertSame(self::BASE . '/', SeoHead::canonical(self::BASE, '/', ['page' => '-3'], ['en']));
    }

    public function test_alternates_are_absolute_per_language(): void
    {
        self::assertSame(
            [
                'x-default' => self::BASE . '/shop?page=3',
                'en' => self::BASE . '/shop?page=3&lang=en',
                'pt-BR' => self::BASE . '/shop?page=3&lang=br',
            ],
            SeoHead::alternates(self::BASE, '/shop', ['page' => '3', 'lang' => 'en', 'q' => 'x'], ['en', 'br']),
        );
        self::assertSame([], SeoHead::alternates(self::BASE, '/shop', [], ['en']));
    }

    public function test_without_a_site_address_an_unvetted_host_never_reaches_the_markup(): void
    {
        $request = \Symfony\Component\HttpFoundation\Request::create('https://evil.test/news');

        self::assertSame(self::BASE, SeoHead::baseOf(self::BASE . '/', $request));
        self::assertSame('', SeoHead::baseOf('', $request));
    }

    public function test_locale_tags(): void
    {
        self::assertSame('ru', SeoHead::langTag('RU'));
        self::assertSame('pt-BR', SeoHead::langTag('br'));
        self::assertSame('ru_RU', SeoHead::ogLocale('ru'));
        self::assertSame('pt_BR', SeoHead::ogLocale('br'));
        self::assertSame('xx', SeoHead::ogLocale('xx'));
    }
}
