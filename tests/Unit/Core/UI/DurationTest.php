<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\UI;

use Flute\Core\UI\Duration;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class DurationTest extends FluteTestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: ?int}> */
    public static function submitted(): iterable
    {
        yield 'script filled seconds' => [['term' => '259200', 'term_amount' => '3', 'term_unit' => 'days'], 259200];
        yield 'two plain fields' => [['term_amount' => '2', 'term_unit' => 'weeks'], 1209600];
        yield 'forever without script' => [['term_amount' => '', 'term_unit' => 'forever'], 0];
        yield 'forever with script' => [['term' => '0', 'term_unit' => 'forever'], 0];
        yield 'zero is not forever by itself' => [['term' => '0', 'term_unit' => 'days'], null];
        yield 'empty seconds fall back to the fields' => [
            ['term' => '', 'term_amount' => '5', 'term_unit' => 'minutes'],
            300,
        ];
        yield 'nothing sent' => [[], null];
        yield 'unknown unit' => [['term_amount' => '5', 'term_unit' => 'years'], null];
        yield 'negative amount' => [['term_amount' => '-5', 'term_unit' => 'days'], null];
        yield 'negative seconds' => [['term' => '-60'], null];
        yield 'fraction' => [['term_amount' => '1.5', 'term_unit' => 'days'], null];
        yield 'array instead of text' => [['term' => ['1'], 'term_amount' => ['1'], 'term_unit' => ['days']], null];
        yield 'absurd amount' => [['term_amount' => '99999999', 'term_unit' => 'months'], null];
    }

    /** @param array<string, mixed> $input */
    #[DataProvider('submitted')]
    public function test_seconds_from_a_submitted_field(array $input, ?int $expected): void
    {
        self::assertSame($expected, Duration::fromInput($input, 'term'));
    }

    public function test_split_picks_the_largest_unit_that_fits_evenly(): void
    {
        self::assertSame([1, 'weeks'], Duration::split(604800));
        self::assertSame([10, 'days'], Duration::split(864000));
        self::assertSame([1, 'months'], Duration::split(2592000));
        self::assertSame([90, 'minutes'], Duration::split(5400));
        self::assertSame([2, 'minutes'], Duration::split(61), 'a remainder is rounded up, never down to zero');
        self::assertSame([0, Duration::FOREVER], Duration::split(0));
        self::assertSame([7, 'days'], Duration::split(604800, ['hours' => 3600, 'days' => 86400]));
    }

    public function test_short_keeps_two_leading_parts(): void
    {
        // Whichever `__()` stub a shared process loaded first prints the key with or without the count.
        $units = static fn(int $seconds): string => (string) preg_replace(
            '/def\\.duration\\.short\\.(\\w+)( \\d+)?/',
            '$1',
            Duration::short($seconds),
        );

        self::assertSame('d h', $units(( 2 * 86400 ) + ( 4 * 3600 ) + ( 59 * 60 )));
        self::assertSame('h min', $units(( 3 * 3600 ) + ( 20 * 60 )));
        self::assertSame('d', $units(86400 + ( 5 * 60 )), 'no gap: days are not followed by minutes');
        self::assertSame('min', $units(20), 'never under a minute');
    }

    public function test_label_names_the_term(): void
    {
        self::assertSame('def.duration.forever', Duration::label(0));
        self::assertSame('3 days', Duration::label(3 * 86400));
        self::assertSame('2 weeks', Duration::label(14 * 86400));
        self::assertSame('45 days', Duration::label(45 * 86400), 'days as typed, not "6 weeks 3 days"');
        self::assertSame('10 years', Duration::label(10 * 365 * 86400));
        self::assertSame('1 month', Duration::label(2629743), 'the average month older sites stored');
        self::assertSame('3 months', Duration::label(3 * 2629743));
    }
}
