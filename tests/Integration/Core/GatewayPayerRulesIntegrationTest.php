<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Modules\Payments\Factories\PaymentDriverFactory;
use Flute\Core\Modules\Payments\Gateway\Field;
use Flute\Core\Modules\Payments\Gateway\GatewayCheckout;
use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\Modules\Payments\Processors\GatewayPaymentDataBuilder;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\FakeNativeGateway;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** A payer field's own validator rules run on the real validator, on top of its type. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class GatewayPayerRulesIntegrationTest extends IntegrationTestCase
{
    public function test_a_value_that_breaks_the_field_rules_is_refused_and_a_valid_one_kept(): void
    {
        $this->bootApp();

        $driver = new FakeNativeGateway();
        $driver->definition = GatewayDefinition::make('FakeNative')->payerFields(
            Field::text('email')->rules('email'),
            Field::text('code')->rules('min-str-len:4'),
        );
        $surfaces = new SurfaceRegistry();
        $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, $driver);
        $checkout = new GatewayCheckout(
            new GatewayRegistry($surfaces, new PaymentDriverFactory()),
            new GatewayPaymentDataBuilder(),
            new InvoiceStates(),
        );

        $ok = $checkout->validatePayer('FakeNative', ['email' => 'payer@example.test', 'code' => 'abcd']);
        $bad = $checkout->validatePayer('FakeNative', ['email' => 'not an address', 'code' => 'abc']);

        self::assertSame([['email' => 'payer@example.test', 'code' => 'abcd'], []], [$ok['values'], $ok['errors']]);
        self::assertSame([[], ['email' => 'lk.pay.field_invalid', 'code' => 'lk.pay.field_invalid']], [
            $bad['values'],
            $bad['errors'],
        ]);
    }
}
