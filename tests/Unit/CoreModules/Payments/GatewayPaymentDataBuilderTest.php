<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments;

use Flute\Core\Modules\Payments\Processors\GatewayPaymentDataBuilder;
use PHPUnit\Framework\TestCase;

final class GatewayPaymentDataBuilderTest extends TestCase
{
    public function test_compute_gateway_amount_without_fee_returns_base(): void
    {
        $builder = new GatewayPaymentDataBuilder();

        $amount = $builder->computeGatewayAmount(100.0, 0);

        self::assertSame(100.0, $amount);
    }

    public function test_compute_gateway_amount_applies_percentage_fee(): void
    {
        $builder = new GatewayPaymentDataBuilder();

        $amount = $builder->computeGatewayAmount(100.0, 10);

        self::assertSame(110.0, $amount);
    }

    public function test_compute_gateway_amount_rounds_to_two_decimals(): void
    {
        $builder = new GatewayPaymentDataBuilder();

        $amount = $builder->computeGatewayAmount(99.99, 3.5);

        self::assertSame(103.49, $amount);
    }

    public function test_compute_gateway_amount_ignores_negative_fee(): void
    {
        $builder = new GatewayPaymentDataBuilder();

        $amount = $builder->computeGatewayAmount(100.0, -5);

        self::assertSame(100.0, $amount);
    }

    public function test_apply_placeholders_substitutes_all_tokens(): void
    {
        $builder = new GatewayPaymentDataBuilder();
        $additional = ['description' => 'Pay {{amount}} {{currency}} for {{transactionId}}'];

        $result = $builder->applyPlaceholders($additional, 150.5, 'TX-42', 'USD');

        self::assertSame('Pay 150.5 USD for TX-42', $result['description']);
    }

    public function test_apply_placeholders_replaces_amount_token_only(): void
    {
        $builder = new GatewayPaymentDataBuilder();
        $additional = ['label' => 'sum={{amount}}'];

        $result = $builder->applyPlaceholders($additional, 99, 'TX-1', '');

        self::assertSame('sum=99', $result['label']);
    }

    public function test_apply_placeholders_leaves_non_string_values_untouched(): void
    {
        $builder = new GatewayPaymentDataBuilder();
        $additional = ['testMode' => true, 'retries' => 3];

        $result = $builder->applyPlaceholders($additional, 100, 'TX-1', 'EUR');

        self::assertSame(['testMode' => true, 'retries' => 3], $result);
    }

    public function test_apply_placeholders_keeps_unrelated_strings(): void
    {
        $builder = new GatewayPaymentDataBuilder();
        $additional = ['static' => 'no tokens here'];

        $result = $builder->applyPlaceholders($additional, 100, 'TX-1', 'EUR');

        self::assertSame('no tokens here', $result['static']);
    }

    public function test_flatten_keys_lifts_nested_entries_to_top_level(): void
    {
        $builder = new GatewayPaymentDataBuilder();
        $paymentData = [
            'amount' => 100,
            'keys' => ['shopId' => 'abc', 'secret' => 'xyz'],
        ];

        $result = $builder->flattenKeys($paymentData);

        self::assertSame(['amount' => 100, 'shopId' => 'abc', 'secret' => 'xyz'], $result);
    }

    public function test_flatten_keys_removes_the_keys_entry(): void
    {
        $builder = new GatewayPaymentDataBuilder();
        $paymentData = ['keys' => ['a' => 1]];

        $result = $builder->flattenKeys($paymentData);

        self::assertArrayNotHasKey('keys', $result);
    }

    public function test_flatten_keys_is_noop_without_keys_entry(): void
    {
        $builder = new GatewayPaymentDataBuilder();
        $paymentData = ['amount' => 50, 'currency' => 'RUB'];

        $result = $builder->flattenKeys($paymentData);

        self::assertSame(['amount' => 50, 'currency' => 'RUB'], $result);
    }

    public function test_flatten_keys_nested_value_overrides_top_level(): void
    {
        $builder = new GatewayPaymentDataBuilder();
        $paymentData = [
            'currency' => 'RUB',
            'keys' => ['currency' => 'USD'],
        ];

        $result = $builder->flattenKeys($paymentData);

        self::assertSame('USD', $result['currency']);
    }
}
