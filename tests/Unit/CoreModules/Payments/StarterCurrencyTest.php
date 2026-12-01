<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments;

use Flute\Core\Modules\Payments\Services\StarterCurrency;
use PHPUnit\Framework\TestCase;

/** The installer seeds the local currency at rate 1 and suggests a balance name from the site language. */
final class StarterCurrencyTest extends TestCase
{
    public function test_locale_picks_the_local_currency_and_balance_name(): void
    {
        self::assertSame(['RUB', '₽'], StarterCurrency::forLocale('ru'));
        self::assertSame(['UAH', '₴'], StarterCurrency::forLocale('UK'));
        self::assertSame(['USD', '$'], StarterCurrency::forLocale('en'));
        self::assertSame(['EUR', '€'], StarterCurrency::forLocale('de'));
    }

    public function test_unknown_locale_falls_back_to_dollars(): void
    {
        self::assertSame(['USD', '$'], StarterCurrency::forLocale('xx'));
    }
}
