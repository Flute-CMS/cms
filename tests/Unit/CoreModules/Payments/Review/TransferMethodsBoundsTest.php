<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Review;

use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Core\Modules\Payments\Review\TransferGateway;
use Flute\Tests\Support\FluteTestCase;

final class TransferMethodsBoundsTest extends FluteTestCase
{
    public function test_a_bound_finer_than_the_currency_or_in_exponent_form_does_not_break_the_page(): void
    {
        $rows = [
            ['details' => 'card', 'min' => '100.555', 'max' => 1.0e3],
            ['details' => 'sbp', 'min' => '100.554'],
            ['details' => 'cash', 'max' => '1e99'],
        ];

        self::assertSame(
            ['sbp', 'cash'],
            array_column(TransferGateway::methodsFor($rows, Money::ofMajor('100.55', 'RUB')), 'details'),
        );
        self::assertSame(
            ['card', 'sbp', 'cash'],
            array_column(TransferGateway::methodsFor($rows, Money::ofMajor('100.56', 'RUB')), 'details'),
        );
    }
}
