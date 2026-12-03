<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Database;

use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Tests\Support\FluteTestCase;

final class CurrencyHasPaymentTest extends FluteTestCase
{
    public function test_a_gateway_matches_by_id_not_by_its_fields(): void
    {
        $linked = new PaymentGateway();
        $linked->id = 7;
        $linked->name = 'Example';
        $currency = new Currency();
        $currency->paymentGateways = [$linked];

        $sameRow = new PaymentGateway();
        $sameRow->id = 7;
        $sameRow->name = 'Renamed in memory';
        $twin = new PaymentGateway();
        $twin->id = 8;
        $twin->name = 'Example';

        self::assertTrue($currency->hasPayment($linked));
        self::assertTrue($currency->hasPayment($sameRow));
        self::assertFalse($currency->hasPayment($twin));
        self::assertFalse($currency->hasPayment(new PaymentGateway()));
    }
}
