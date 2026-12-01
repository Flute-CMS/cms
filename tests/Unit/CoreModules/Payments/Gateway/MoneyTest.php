<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway;

use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

final class MoneyTest extends FluteTestCase
{
    public function test_two_decimal_currency(): void
    {
        $money = Money::ofMajor('199.90', 'rub');

        self::assertSame(19990, $money->minor);
        self::assertSame('RUB', $money->currency);
        self::assertSame('199.90', $money->decimal());
        self::assertSame('199.90', Money::ofMinor(19990, 'RUB')->decimal());
    }

    public function test_zero_decimal_currency_is_not_scaled(): void
    {
        self::assertSame(500, Money::ofMajor('500', 'JPY')->minor);
        self::assertSame('500', Money::ofMinor('500', 'JPY')->decimal());
    }

    public function test_three_decimal_currency(): void
    {
        self::assertSame(1500, Money::ofMajor('1.5', 'KWD')->minor);
        self::assertSame('1.500', Money::ofMinor(1500, 'KWD')->decimal());
    }

    public function test_string_is_parsed_without_float_rounding(): void
    {
        // (int) (1.15 * 100) is 114 in float arithmetic.
        self::assertSame(115, Money::ofMajor('1.15', 'USD')->minor);
        self::assertSame(9007199254740993, Money::ofMajor('90071992547409.93', 'USD')->minor);
        self::assertSame(10000, Money::ofMajor('100,00', 'EUR')->minor);
        self::assertSame(10000, Money::ofMajor('100.000000', 'EUR')->minor);
        self::assertSame(100, Money::ofMajor(1, 'EUR')->minor);
    }

    public function test_float_is_rounded_to_the_currency_exponent(): void
    {
        self::assertSame(115, Money::ofMajor(1.15, 'USD')->minor);
        self::assertSame(1050, Money::ofMajor(10.499999999, 'USD')->minor);
        self::assertSame(42, Money::ofMajor(42.0, 'JPY')->minor);
        self::assertSame(100, Money::ofMajor(99.7, 'JPY')->minor);
        self::assertSame(0, Money::ofMajor(0.0, 'USD')->minor);
    }

    public function test_padding_around_an_amount_or_a_code_is_ignored(): void
    {
        self::assertSame(100, Money::ofMinor(' 100 ', 'USD')->minor);
        self::assertSame(1050, Money::ofMajor(' 10.50 ', 'USD')->minor);
        self::assertSame('USD', Money::ofMinor(1, ' usd ')->currency);
    }

    public function test_places_reads_any_spelling_of_a_code_and_defaults_to_two(): void
    {
        self::assertSame(0, Money::places(' jpy '));
        self::assertSame(3, Money::places('kwd'));
        self::assertSame(2, Money::places(null));
        self::assertSame(2, Money::places('XYZ'));
    }

    public function test_equals_compares_amount_and_currency(): void
    {
        self::assertTrue(Money::ofMinor(100, 'USD')->equals(Money::ofMajor('1.00', 'usd')));
        self::assertFalse(Money::ofMinor(100, 'USD')->equals(Money::ofMinor(100, 'EUR')));
        self::assertFalse(Money::ofMinor(100, 'USD')->equals(Money::ofMinor(101, 'USD')));
    }

    /** @return iterable<string, array{0: callable(): Money}> */
    public static function invalid(): iterable
    {
        yield 'negative major' => [static fn(): Money => Money::ofMajor('-1.00', 'USD')];
        yield 'negative minor' => [static fn(): Money => Money::ofMinor(-1, 'USD')];
        yield 'garbage' => [static fn(): Money => Money::ofMajor('12abc', 'USD')];
        yield 'empty' => [static fn(): Money => Money::ofMajor('', 'USD')];
        yield 'exponent form' => [static fn(): Money => Money::ofMajor('1e3', 'USD')];
        yield 'sub-minor precision' => [static fn(): Money => Money::ofMajor('1.005', 'USD')];
        yield 'fraction of a zero-decimal currency' => [static fn(): Money => Money::ofMajor('10.5', 'JPY')];
        yield 'minor with a fraction' => [static fn(): Money => Money::ofMinor('10.5', 'USD')];
        yield 'bad currency' => [static fn(): Money => Money::ofMinor(1, 'RUBLE')];
        yield 'overflow' => [static fn(): Money => Money::ofMajor('99999999999999999999', 'USD')];
        yield 'nan' => [static fn(): Money => Money::ofMajor(NAN, 'USD')];
    }

    #[DataProvider('invalid')]
    public function test_invalid_input_is_rejected(callable $make): void
    {
        $this->expectException(InvalidArgumentException::class);

        $make();
    }
}
