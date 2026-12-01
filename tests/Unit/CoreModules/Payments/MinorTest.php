<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments;

use Flute\Core\Modules\Payments\Services\Minor;
use Flute\Core\Modules\Payments\Services\WalletLedger;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

final class MinorTest extends FluteTestCase
{
    /** @return iterable<string, array{int|float|string, int}> */
    public static function amounts(): iterable
    {
        yield 'float noise of 0.1 + 0.2' => [0.1 + 0.2, 30];
        yield 'float that sits below its decimal' => [1.005, 101];
        yield 'float 2.675' => [2.675, 268];
        yield 'float 33.335' => [33.335, 3334];
        yield 'float 19.99' => [19.99, 1999];
        yield 'float product 19.99 x 91.2345' => [19.99 * 91.2345, 182378];
        yield 'negative float' => [-12.345, -1235];
        yield 'int' => [7, 700];
        yield 'string with three decimals, tie' => ['33.335', 3334];
        yield 'string below the tie' => ['33.3349', 3333];
        yield 'string with a comma' => ['10,5', 1050];
        yield 'negative string' => ['-0.005', -1];
        yield 'what a decimal(10,2) column returns' => ['99999999.99', 9999999999];
        yield 'zero' => ['0.00', 0];
        yield 'padded string' => [' 10.5 ', 1050];
        yield 'fifteen integer digits' => ['999999999999999', 99999999999999900];
    }

    #[DataProvider('amounts')]
    public function test_an_amount_becomes_exact_minor_units(int|float|string $amount, int $minor): void
    {
        self::assertSame($minor, Minor::of($amount));
    }

    public function test_the_wallet_bridge_is_the_same_function(): void
    {
        self::assertSame(Minor::of(0.1 + 0.2), WalletLedger::minor(0.1 + 0.2));
        self::assertSame(101, WalletLedger::minor(1.005));
    }

    public function test_the_scale_follows_the_currency(): void
    {
        self::assertSame(10125, Minor::of('10.125', 3));
        self::assertSame(10125, Minor::of(10.125, 3));
        self::assertSame(101, Minor::of('100.5', 0));
        self::assertSame(100, Minor::of('100.49', 0));
    }

    public function test_a_float_is_read_to_four_digits_past_the_unit(): void
    {
        // 1.0049951 is 1.00500 at three digits past the unit, 1.004995 at four.
        self::assertSame(100, Minor::of(1.0049951));
        // 1.0049999 is 1.005000 at four digits, 1.0049999 at five.
        self::assertSame(101, Minor::of(1.0049999));
        self::assertSame(101, Minor::of(100.49996, 0));
        // A rate keeps all eight of its places, not the six of a bare %F.
        self::assertSame(12345678, Minor::convert(100000000, 0.12345678));
    }

    public function test_garbage_is_refused_not_read_as_zero(): void
    {
        foreach (['', 'abc', '1e3', '1.2.3', '1000000000000000', NAN, INF] as $bad) {
            try {
                Minor::of($bad);
                self::fail('accepted ' . var_export($bad, true));
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function test_back_to_major_units(): void
    {
        self::assertSame('12.05', Minor::decimal(1205));
        self::assertSame('-0.05', Minor::decimal(-5));
        self::assertSame('0.00', Minor::decimal(0));
        self::assertSame(12.05, Minor::major(1205));
        self::assertSame(-0.3, Minor::major(-30));
        self::assertSame(0.3, Minor::major(Minor::of(0.1) + Minor::of(0.2)));
        self::assertSame('123', Minor::decimal(123, 0));
        self::assertSame('-5', Minor::decimal(-5, 0));
        self::assertSame('-0.005', Minor::decimal(-5, 3));
    }

    public function test_a_percent_share_is_rounded_once_half_away_from_zero(): void
    {
        self::assertSame(58, Minor::percent(1999, 2.9)); // 57.971
        self::assertSame(1, Minor::percent(50, 1)); // 0.5
        self::assertSame(0, Minor::percent(49, 1)); // 0.49
        self::assertSame(-1, Minor::percent(-50, 1));
        self::assertSame(1235, Minor::percent(10000, '12.345'));
        self::assertSame(0, Minor::percent(1999, 0));
        self::assertSame(999999, Minor::percent(100, '999999'));
    }

    public function test_a_percent_of_seven_integer_digits_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Minor::percent(100, '1000000');
    }

    public function test_a_rate_of_ten_integer_digits_is_the_largest_accepted(): void
    {
        self::assertSame(9999999999, Minor::convert(1, '9999999999'));

        $this->expectException(InvalidArgumentException::class);

        Minor::convert(1, '10000000000');
    }

    public function test_conversion_by_a_rate_equals_exact_decimal_arithmetic(): void
    {
        // 19.99 x 91.2345 = 1823.777655
        self::assertSame(182378, Minor::convert(1999, 91.2345));
        self::assertSame(182378, Minor::convert(1999, '91.23450000'));
        // 33.33 x 0.0105 = 0.349965
        self::assertSame(35, Minor::convert(3333, 0.0105));
        // 0.30 x 1.1 = 0.33
        self::assertSame(33, Minor::convert(Minor::of(0.1 + 0.2), 1.1));
        // 1.00 x 0.005 = 0.005: the tie goes up
        self::assertSame(1, Minor::convert(100, '0.005'));
        self::assertSame(0, Minor::convert(100, '0.00499999'));
        self::assertSame(1999, Minor::convert(1999, 1));
        // 10 000 000.00 x 9.99999999 does not overflow on the way
        self::assertSame(9999999990, Minor::convert(1000000000, '9.99999999'));
    }

    public function test_conversion_matches_bcmath_on_random_pairs(): void
    {
        if (!function_exists('bcmul')) {
            self::markTestSkipped('bcmath is not loaded');
        }

        mt_srand(20261009);
        for ($i = 0; $i < 2000; $i++) {
            $minor = mt_rand(1, 1_000_000_000);
            $rate = sprintf('%d.%08d', mt_rand(0, 2000), mt_rand(0, 99_999_999));
            $exact = bcadd(bcmul((string) $minor, $rate, 10), '0.5', 0);

            self::assertSame((int) $exact, Minor::convert($minor, $rate), "{$minor} x {$rate}");
        }
    }

    public function test_a_share_never_exceeds_the_whole_and_survives_large_amounts(): void
    {
        // 110.00 credited, 30.00 of 100.00 refunded
        self::assertSame(3300, Minor::share(11000, 3000, 10000));
        // a third of 100.00: 33.33, the last part is taken as the remainder by the caller
        self::assertSame(3333, Minor::share(10000, 3333, 9999));
        // ten-digit operands: the product does not fit 64 bits
        self::assertSame(3_333_333_333, Minor::share(9_999_999_999, 3_333_333_333, 9_999_999_999));
        self::assertSame(9_999_999_999, Minor::share(9_999_999_999, 9_999_999_999, 9_999_999_999));
        // the factor's top bit counts: PHP_INT_MAX / PHP_INT_MAX
        self::assertSame(1, Minor::share(1, PHP_INT_MAX, PHP_INT_MAX));
    }

    public function test_a_share_of_nothing_is_refused_not_divided_by_zero(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Minor::share(100, 1, 0);
    }

    public function test_four_quintillion_minor_units_is_the_ceiling(): void
    {
        self::assertSame(4_000_000_000_000_000_000, Minor::share(4_000_000_000_000_000_000, 1, 1));

        $this->expectException(InvalidArgumentException::class);

        Minor::share(4_000_000_000_000_000_000, 2, 1);
    }

    public function test_a_rate_or_amount_outside_the_columns_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Minor::convert(100, '-1');
    }
}
