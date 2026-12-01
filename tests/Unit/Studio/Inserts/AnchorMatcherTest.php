<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Inserts;

use Flute\Core\Modules\Studio\Inserts\AnchorMatcher;
use Flute\Core\Modules\Studio\Inserts\ElementFingerprint;
use Flute\Core\Modules\Studio\Inserts\HtmlTagScanner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Real pages of the standard theme, mutated the way theme updates mutate them. */
final class AnchorMatcherTest extends TestCase
{
    private const SOCIALS = '<h6 class="footer__socials-title">';

    private const LOGIN = '<a   class="link navbar__actions-login"';

    private const CARD = '<h3 class="fs-feature-cards__card-title">';

    /** @return iterable<string, array{string, string, callable(string): string, ?string}> */
    public static function mutations(): iterable
    {
        $same = static fn(string $h): string => $h;

        yield 'unchanged footer heading' => ['home', self::SOCIALS, $same, self::SOCIALS];
        yield 'unchanged header login' => ['home', self::LOGIN, $same, self::LOGIN];
        yield 'class renamed' => [
            'home',
            self::SOCIALS,
            static fn(string $h): string => str_replace(self::SOCIALS, '<h6 class="footer__socials-heading">', $h),
            '<h6 class="footer__socials-heading">',
        ];
        yield 'class added to a multi-class link' => [
            'home',
            self::LOGIN,
            static fn(string $h): string => str_replace(self::LOGIN, '<a class="link navbar__login btn"', $h),
            '<a class="link navbar__login btn"',
        ];
        yield 'same-tag sibling added before an ancestor' => [
            'home',
            self::SOCIALS,
            static fn(string $h): string => str_replace(
                '<div class="footer__socials"',
                '<div class="footer__promo">New</div><div class="footer__socials"',
                $h,
            ),
            self::SOCIALS,
        ];
        yield 'text changed' => [
            'home',
            self::SOCIALS,
            static fn(string $h): string => str_replace(self::SOCIALS . 'Our Socials', self::SOCIALS . 'Мы в сети', $h),
            self::SOCIALS,
        ];
        yield 'wrapper added around the element' => [
            'home',
            self::SOCIALS,
            static fn(string $h): string => (
                preg_replace(
                    '#(<h6 class="footer__socials-title">.*?</h6>)#s',
                    '<div class="footer__head">$1</div>',
                    $h,
                    1,
                ) ?? $h
            ),
            self::SOCIALS,
        ];
        yield 'element removed' => [
            'home',
            self::SOCIALS,
            static fn(string $h): string => (
                preg_replace('#<h6 class="footer__socials-title">.*?</h6>#s', '', $h, 1) ?? $h
            ),
            null,
        ];
        yield 'login removed' => [
            'home',
            self::LOGIN,
            static fn(string $h): string => (
                preg_replace('#<a   class="link navbar__actions-login".*?</a>#s', '', $h, 1) ?? $h
            ),
            null,
        ];
    }

    /** @param callable(string): string $mutate */
    #[DataProvider('mutations')]
    public function test_finds_or_loses(string $page, string $target, callable $mutate, ?string $expected): void
    {
        $html = self::fixture($page);
        $fp = self::fingerprint($html, $target);
        $mutated = $mutate($html);

        $els = HtmlTagScanner::scan($mutated);
        $found = ( new AnchorMatcher($mutated, $els) )->match($fp);

        if ($expected === null) {
            self::assertNull(
                $found,
                'removed element must be lost, got ' . ( $found === null ? '' : self::open($mutated, $els, $found) ),
            );

            return;
        }

        self::assertNotNull($found, 'anchor lost');
        self::assertSame(strpos($mutated, $expected), $els[$found]['openStart'], self::open($mutated, $els, $found));
    }

    public function test_identical_cards_resolve_by_position(): void
    {
        $html =
            preg_replace('#(' . preg_quote(self::CARD, '#') . ')[^<]*#u', '$1Same card', self::fixture('home')) ?? '';
        $els = HtmlTagScanner::scan($html);
        $matcher = new AnchorMatcher($html, $els);
        $cards = array_values(array_filter(
            array_keys($els),
            static fn(int $i): bool => substr($html, $els[$i]['openStart'], strlen(self::CARD)) === self::CARD,
        ));

        self::assertCount(3, $cards);

        foreach ($cards as $n => $card) {
            $fp = $matcher->describe($card);
            self::assertSame($n, $fp->ordinal);
            self::assertSame($card, ( new AnchorMatcher($html, $els) )->match($fp), 'card ' . $n);
        }
    }

    public function test_exact_ties_go_to_the_ordinal(): void
    {
        $html = '<div id="left"><p class="x">Same</p></div><div id="right"><p class="x">Same</p></div>';
        $els = HtmlTagScanner::scan($html);
        $fp = new ElementFingerprint(tag: 'p', classes: ['x'], root: '#gone', text: 'Same', ordinal: 1);

        self::assertSame(3, ( new AnchorMatcher($html, $els) )->match($fp));
    }

    public function test_stable_id_is_decisive(): void
    {
        $html = '<div class="a" id="promo">x</div><div class="a b">x</div>';
        $els = HtmlTagScanner::scan($html);
        $fp = new ElementFingerprint(tag: 'div', id: 'promo', classes: ['a', 'b', 'c'], text: 'nothing alike');

        self::assertSame(0, ( new AnchorMatcher($html, $els) )->match($fp));
    }

    public function test_every_fixture_element_finds_itself(): void
    {
        foreach (['home', 'profile', 'page'] as $page) {
            $html = self::fixture($page);
            $els = HtmlTagScanner::scan($html);
            $matcher = new AnchorMatcher($html, $els);
            $misses = 0;
            $checked = 0;

            foreach ($els as $i => $el) {
                if (
                    ( $i % 7 ) !== 0
                    || in_array($el['tag'], ['html', 'head', 'script', 'style', 'meta', 'link', 'title'], true)
                ) {
                    continue;
                }

                $checked++;
                $misses += $matcher->match($matcher->describe($i)) === $i ? 0 : 1;
            }

            self::assertLessThanOrEqual(
                (int) ( $checked * 0.02 ),
                $misses,
                "{$page}: {$misses}/{$checked} self-matches failed",
            );
        }
    }

    public function test_matching_is_fast(): void
    {
        $html = self::fixture('home');
        $fps = array_map(static fn(string $t): ElementFingerprint => self::fingerprint(
            $html,
            $t,
        ), [self::SOCIALS, self::LOGIN, self::CARD]);
        $start = self::cpuTimeMs();
        $els = HtmlTagScanner::scan($html);
        $matcher = new AnchorMatcher($html, $els);

        foreach ($fps as $fp) {
            self::assertNotNull($matcher->match($fp));
        }

        $ms = self::cpuTimeMs() - $start;
        self::assertLessThan(80, $ms, 'scan + 3 matches used ' . $ms . 'ms of CPU time');
    }

    private static function cpuTimeMs(): float
    {
        $usage = getrusage();
        self::assertIsArray($usage);

        return (
            ( ( $usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec'] ) * 1000 )
            + ( ( $usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec'] ) / 1000 )
        );
    }

    private static function fingerprint(string $html, string $target): ElementFingerprint
    {
        $els = HtmlTagScanner::scan($html);
        $at = strpos($html, $target);
        self::assertNotFalse($at, $target);

        foreach ($els as $i => $el) {
            if ($el['openStart'] === $at) {
                return ElementFingerprint::fromArray(
                    (new AnchorMatcher($html, $els))
                        ->describe($i)
                        ->toArray(),
                );
            }
        }

        self::fail('no element at ' . $target);
    }

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../Fixtures/inserts/' . $name . '.html');
    }

    /** @param list<array{openStart: int, openEnd: int}> $els */
    private static function open(string $html, array $els, int $i): string
    {
        return substr($html, $els[$i]['openStart'], min(120, $els[$i]['openEnd'] - $els[$i]['openStart']));
    }
}
