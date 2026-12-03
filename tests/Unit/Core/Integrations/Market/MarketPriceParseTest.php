<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Integrations\Market;

use Flute\Core\Integrations\Market\MarketPriceRefresh;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MarketPriceParseTest extends TestCase
{
    /** @return iterable<string, array{0: mixed, 1: ?int}> */
    public static function answers(): iterable
    {
        yield 'rubles with a comma' => ['2660,07 руб.', 266007];
        yield 'dollars with thousands' => ['$1,234.56', 123456];
        yield 'euro with dashes' => ['215,--€', 21500];
        yield 'one decimal' => ['12,5 zł', 1250];
        yield 'whole number' => ['596₸', 59600];
        yield 'thousands only' => ['$1,234', 123400];
        yield 'spaced thousands' => ['1 234,56 руб.', 123456];
        yield 'no digits' => ['—', null];
        yield 'missing' => [null, null];
    }

    #[DataProvider('answers')]
    public function test_steam_price_text_becomes_minor_units(mixed $text, ?int $minor): void
    {
        self::assertSame($minor, MarketPriceRefresh::parseSteamPrice($text));
    }
}
