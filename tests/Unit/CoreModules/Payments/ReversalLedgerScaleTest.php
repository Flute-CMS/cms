<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments;

use Flute\Core\Modules\Payments\Services\ReversalLedger;
use Flute\Tests\Support\FluteTestCase;

final class ReversalLedgerScaleTest extends FluteTestCase
{
    public function test_the_ledger_counts_in_the_currency_own_minor_unit(): void
    {
        self::assertSame([3, 0, 2, 2], [
            ReversalLedger::places('KWD'),
            ReversalLedger::places('jpy'),
            ReversalLedger::places('USD'),
            ReversalLedger::places('COINS'),
        ]);
    }

    public function test_legacy_hundredths_and_new_rows_fold_into_the_invoice_scale(): void
    {
        $kwd = [
            ['gateway_amount_places' => null, 'refunded' => '500'],
            ['gateway_amount_places' => 3, 'refunded' => '5805'],
        ];
        self::assertSame(10805, ReversalLedger::folded($kwd, 3), '5.00 legacy + 5.805 = the whole 10.805');
        self::assertSame(500, ReversalLedger::folded([['gateway_amount_places' => null, 'refunded' => 50000]], 0));
    }

    public function test_a_finer_amount_rounds_up_and_does_not_survive_the_round_trip(): void
    {
        self::assertSame(1081, ReversalLedger::rescale(10805, 3, 2));
        self::assertNotSame(10805, ReversalLedger::rescale(ReversalLedger::rescale(10805, 3, 2), 2, 3));
        self::assertSame(10800, ReversalLedger::rescale(1080, 2, 3));
        self::assertSame(501, ReversalLedger::rescale(50050, 2, 0));
    }

    public function test_a_row_amount_is_shown_in_its_own_scale(): void
    {
        self::assertSame(['10.805', '1 234.50', '500'], [
            ReversalLedger::shown(10805, 3),
            ReversalLedger::shown(123450, null),
            ReversalLedger::shown(500, 0),
        ]);
    }
}
