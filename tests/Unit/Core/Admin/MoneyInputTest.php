<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Payment\Support\MoneyInput;
use Flute\Tests\Support\FluteTestCase;

final class MoneyInputTest extends FluteTestCase
{
    public function test_a_number_the_column_holds_is_returned_as_the_column_will_store_it(): void
    {
        self::assertSame(0.0, MoneyInput::amount('0'));
        self::assertSame(99_999_999.99, MoneyInput::amount('99999999.99'));
        self::assertSame(12.35, MoneyInput::amount(' 12,345 '));
        self::assertSame(999.99, MoneyInput::percent(999.99));
        self::assertSame(0.00000001, MoneyInput::rate('0.00000001'));
        self::assertSame(9_999_999_999.0, MoneyInput::rate(9_999_999_999));
    }

    public function test_anything_else_is_null_and_never_clamped(): void
    {
        foreach (['100000000', '99999999.995', '-0.01', '', 'abc', null, [], true, 'INF', '1e400'] as $bad) {
            self::assertNull(MoneyInput::amount($bad), var_export($bad, true));
        }
        foreach (['1000', '999.995', '-1'] as $bad) {
            self::assertNull(MoneyInput::percent($bad), $bad);
        }
        foreach (['0', '0.000000001', '10000000000', '-1'] as $bad) {
            self::assertNull(MoneyInput::rate($bad), $bad);
        }
    }
}
