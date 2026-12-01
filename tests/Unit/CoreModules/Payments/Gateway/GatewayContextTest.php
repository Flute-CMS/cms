<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway;

use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Gateway\GatewayContext;
use Flute\Core\Modules\Payments\Gateway\GatewayHttp;
use Flute\Core\Modules\Payments\Gateway\GatewaySettings;
use Flute\Core\Modules\Payments\Gateway\HttpResult;
use Flute\Core\Modules\Payments\Gateway\PaymentMethods;
use Flute\Core\Modules\Payments\Gateway\PaymentUrls;
use Flute\Tests\Support\FluteTestCase;
use ReflectionProperty;

final class GatewayContextTest extends FluteTestCase
{
    public function test_each_gateway_gets_its_own_outbound_service(): void
    {
        self::assertSame('payments.Alpha', $this->service($this->context('Alpha')->http));
        self::assertSame('payments.Beta', $this->service($this->context('Beta')->http));
    }

    public function test_a_given_client_is_kept(): void
    {
        $http = new GatewayHttp('payments.Given');

        self::assertSame($http, $this->context('Alpha', $http)->http);
    }

    public function test_settings_read_missing_keys_as_their_defaults_and_numbers_as_text(): void
    {
        $settings = new GatewaySettings(['limit' => 15, 'on' => 'yes']);

        self::assertSame('15', $settings->string('limit'));
        self::assertFalse($settings->bool('missing'));
        self::assertTrue($settings->bool('on'));
        self::assertSame(0, $settings->int('missing'));
    }

    public function test_only_2xx_is_ok(): void
    {
        self::assertTrue(( new HttpResult(200, '') )->ok());
        self::assertTrue(( new HttpResult(299, '') )->ok());
        self::assertFalse(( new HttpResult(300, '') )->ok());
        self::assertFalse(( new HttpResult(199, '') )->ok());
    }

    public function test_an_invoice_keeps_the_rate_it_was_created_with_and_has_none_without_one(): void
    {
        $stamped = new PaymentInvoice();
        $stamped->setAdditional(['fee' => '2.5']);

        self::assertSame(2.5, PaymentMethods::invoiceFee($stamped, null));
        self::assertSame(0.0, PaymentMethods::invoiceBonus(new PaymentInvoice(), null));
    }

    private function context(string $id, ?GatewayHttp $http = null): GatewayContext
    {
        return new GatewayContext($id, new GatewaySettings([]), false, new PaymentUrls($id), $http);
    }

    private function service(GatewayHttp $http): string
    {
        return (string) ( new ReflectionProperty(GatewayHttp::class, 'service') )->getValue($http);
    }
}
