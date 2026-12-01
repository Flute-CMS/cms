<?php

declare(strict_types = 1);

namespace Flute\Core\Validator {
    // FluteValidator::addError() formats messages with __(), wired only by the full bootstrap.
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array|string $replacements = [], ?string $locale = null): string
        {
            return $key;
        }
    }
}

namespace Flute\Admin\Packages\Payment\Support {
    use Flute\Tests\Unit\Core\Http\Fixtures\NoFlashHttpValidator;

    if (!function_exists(__NAMESPACE__ . '\\validator')) {
        function validator(): NoFlashHttpValidator
        {
            return new NoFlashHttpValidator();
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array|string $replacements = [], ?string $locale = null): string
        {
            return $key;
        }
    }
}

namespace Flute\Tests\Unit\Core\Admin {
    use Flute\Admin\Packages\Payment\Support\DriverFields;
    use Flute\Tests\Support\FluteTestCase;

    /**
     * Driver settings are rendered and validated from the driver's own rules.
     * Shipped drivers key their rules `settings__secret` while Omnipay reads
     * `secret`: validation must match the prefixed rule to the plain setting, or
     * a filled key is rejected (and an empty one accepted).
     */
    final class PaymentDriverFieldsTest extends FluteTestCase
    {
        public function test_prefixed_rules_validate_plain_settings(): void
        {
            $rules = ['secret' => ['required', 'string']];

            self::assertSame([], DriverFields::validate($rules, ['secret' => 'sk_live_1']));
            self::assertArrayHasKey('settings__secret', DriverFields::validate($rules, ['secret' => '']));
            self::assertArrayHasKey('settings__secret', DriverFields::validate($rules, []));
        }

        public function test_secret_detection_and_labels(): void
        {
            self::assertTrue(DriverFields::isSecret('secretKey'));
            self::assertTrue(DriverFields::isSecret('apiKey'));
            self::assertFalse(DriverFields::isSecret('publicKey'));
            self::assertFalse(DriverFields::isSecret('merchantId'));
            self::assertTrue(DriverFields::isBoolean('testMode', []));
            self::assertTrue(DriverFields::isBoolean('sandbox', ['boolean']));
            self::assertSame('Merchant ID', DriverFields::label('merchantId'));
            self::assertSame('Secret key', DriverFields::label('secret_key'));
        }
    }
}
