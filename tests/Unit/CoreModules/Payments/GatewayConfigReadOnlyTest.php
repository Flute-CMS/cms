<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments;

use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Modules\Payments\Commands\EncryptGatewaysCommand;
use Flute\Core\Modules\Payments\Factories\GatewayFactory;
use Flute\Tests\Support\FluteTestCase;
use ReflectionMethod;

/**
 * Reading a gateway config happens on the payment path and must never write: re-encrypting a legacy row there turned a payment into a gateway UPDATE.
 * Secrets are encrypted on write by PaymentGateway::setSettings(); legacy rows are migrated by `payments:encrypt-gateways`.
 */
final class GatewayConfigReadOnlyTest extends FluteTestCase
{
    public function test_reading_a_legacy_plaintext_config_leaves_the_row_untouched(): void
    {
        $gateway = new PaymentGateway();
        $gateway->additional = '{"merchantId":"m1","keys":{"secretKey":"s1"},"testMode":"true"}';

        $config = $this->decryptConfig($gateway);

        self::assertSame(['merchantId' => 'm1', 'testMode' => true, 'secretKey' => 's1'], $config);
        self::assertSame(
            '{"merchantId":"m1","keys":{"secretKey":"s1"},"testMode":"true"}',
            $gateway->additional,
            'the payment path must not rewrite the gateway config',
        );
    }

    public function test_encrypt_gateways_command_detects_plaintext_rows(): void
    {
        self::assertTrue(EncryptGatewaysCommand::isPlaintextJson('{"merchantId":"m1"}'));
        self::assertFalse(EncryptGatewaysCommand::isPlaintextJson('eyJpdiI6-not-json'));
    }

    private function decryptConfig(PaymentGateway $gateway): array
    {
        $method = new ReflectionMethod(GatewayFactory::class, 'decryptConfig');
        $method->setAccessible(true);

        return $method->invoke(new GatewayFactory(), $gateway);
    }
}
