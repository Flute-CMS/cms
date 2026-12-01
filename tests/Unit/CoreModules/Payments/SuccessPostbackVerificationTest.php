<?php

declare(strict_types = 1);

/** The return-address postback finds its invoice through the shared, config-gated resolver, never a recursive guess over the body. */

namespace Flute\Core\Modules\Payments\Processors {
    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(string $key, mixed $default = null): mixed
        {
            return $default;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\logs')) {
        function logs(): object
        {
            return new class() {
                public function __call(string $name, array $arguments): void
                {
                }
            };
        }
    }
}

namespace Flute\Tests\Unit\CoreModules\Payments {
    use Flute\Core\Modules\Payments\Processors\GatewayCompletionResolver;
    use Flute\Tests\Support\FluteTestCase;

    final class SuccessPostbackVerificationTest extends FluteTestCase
    {
        /**
         * lk.allow_legacy_payment_callback_lookup defaults to off, so an unknown
         * payload shape resolves to nothing instead of guessing ids against the DB.
         */
        public function test_unknown_payload_shape_resolves_to_nothing_by_default(): void
        {
            $resolved = ( new GatewayCompletionResolver() )->resolveTransactionId([
                'status' => 'success',
                'weird_field' => '123456789012',
                'nested' => ['deep' => '123456789012'],
            ]);

            self::assertSame('', $resolved);
        }
    }
}
