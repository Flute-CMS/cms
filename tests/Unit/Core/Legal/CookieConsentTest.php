<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Legal;

use Flute\Core\Legal\CookieConsent;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class CookieConsentTest extends FluteTestCase
{
    /**
     * @return iterable<string, array{0: ?string, 1: list<string>}>
     */
    public static function cookieValues(): iterable
    {
        yield 'all' => ['all', ['necessary', 'analytics', 'marketing']];
        yield 'all, messy case and spaces' => ['  ALL ', ['necessary', 'analytics', 'marketing']];
        yield 'necessary only' => ['necessary', ['necessary']];
        yield 'undecided (no cookie)' => [null, []];
        yield 'empty' => ['', []];
        yield 'garbage' => ['analytics', []];
        yield 'injection attempt' => ['all;path=/', []];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('cookieValues')]
    public function test_parse(?string $raw, array $expected): void
    {
        self::assertSame($expected, CookieConsent::parse($raw));
    }

    public function test_allows_respects_the_choice(): void
    {
        self::assertTrue(CookieConsent::allows('analytics', 'all'));
        self::assertFalse(CookieConsent::allows('analytics', 'necessary'));
        self::assertFalse(CookieConsent::allows('analytics', null));
        self::assertTrue(CookieConsent::allows('necessary', null));
    }

    public function test_disabled_banner_grants_everything(): void
    {
        self::assertTrue(CookieConsent::allows('marketing', null, enabled: false));
    }

    public function test_defer_makes_scripts_inert_and_tags_the_category(): void
    {
        $html = '<script src="https://counter.example/tag.js"></script><SCRIPT>track()</SCRIPT><p>kept</p>';

        $deferred = CookieConsent::defer($html, 'analytics');

        self::assertSame(2, substr_count($deferred, '<script type="text/plain" data-consent="analytics"'));
        self::assertStringContainsString('<p>kept</p>', $deferred);
    }

    public function test_defer_sanitizes_the_category_attribute(): void
    {
        $deferred = CookieConsent::defer('<script></script>', 'x" onload="alert(1)');

        self::assertStringContainsString('data-consent="xonloadalert1"', $deferred);
    }

    public function test_defer_is_a_no_op_when_disabled_or_necessary(): void
    {
        $html = '<script>track()</script>';

        self::assertSame($html, CookieConsent::defer($html, 'analytics', enabled: false));
        self::assertSame($html, CookieConsent::defer($html, 'necessary'));
    }
}
