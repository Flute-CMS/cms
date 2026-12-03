<?php

declare(strict_types = 1);

namespace Flute\Core\Validator {
    // __() is wired only by the full bootstrap: define a namespace-local passthrough so it never collides with the global shims.
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array|string $replacements = [], ?string $locale = null): string
        {
            return $key;
        }
    }
}

namespace Flute\Tests\Unit\CoreModules\Profile\Requests {
    use Flute\Core\Http\Exceptions\ValidationException;
    use Flute\Core\Modules\Profile\Requests\AddBalanceRequest;
    use Flute\Core\Modules\Profile\Requests\RemoveBalanceRequest;
    use Flute\Core\Support\FluteRequest;
    use Flute\Tests\Support\FluteTestCase;
    use Flute\Tests\Unit\Core\Http\Fixtures\NoFlashHttpValidator;

    /** Balance Request-DTOs: AddBalanceRequest and RemoveBalanceRequest share rules. */
    final class AddBalanceRequestTest extends FluteTestCase
    {
        public function test_valid_amount_is_validated_and_cast(): void
        {
            $form = $this->makeAddBalance(['amount' => '25.50']);

            self::assertSame(['amount' => '25.50'], $form->validated());
            self::assertSame(25.5, $form->float('amount'));
        }

        public function test_remove_balance_shares_the_same_contract(): void
        {
            $request = FluteRequest::create('/api/profile/1/remove-balance', 'POST', ['amount' => '10']);
            $form = ( new RemoveBalanceRequest($request, new NoFlashHttpValidator()) )->validate();

            self::assertSame(['amount' => '10'], $form->validated());
            self::assertSame(10.0, $form->float('amount'));
        }

        public function test_missing_amount_throws_validation_exception_keyed_amount(): void
        {
            $form = new AddBalanceRequest(
                FluteRequest::create('/api/profile/1/add-balance', 'POST', []),
                new NoFlashHttpValidator(),
            );

            try {
                $form->validate();
                self::fail('Expected ValidationException for missing amount.');
            } catch (ValidationException $exception) {
                self::assertArrayHasKey('amount', $exception->getErrors());
            }
        }

        public function test_zero_amount_violates_min_rule(): void
        {
            $form = new AddBalanceRequest(FluteRequest::create('/api/profile/1/add-balance', 'POST', [
                'amount' => '0',
            ]), new NoFlashHttpValidator());

            try {
                $form->validate();
                self::fail('Expected ValidationException for amount below min:0.01.');
            } catch (ValidationException $exception) {
                self::assertArrayHasKey('amount', $exception->getErrors());
            }
        }

        public function test_unvalidated_keys_do_not_leak_into_validated_data(): void
        {
            $form = $this->makeAddBalance(['amount' => '5', 'admin' => '1']);

            self::assertSame(['amount' => '5'], $form->validated());
            self::assertArrayNotHasKey('admin', $form->validated());
        }

        /**
         * @param array<string, mixed> $payload
         */
        private function makeAddBalance(array $payload): AddBalanceRequest
        {
            $request = FluteRequest::create('/api/profile/1/add-balance', 'POST', $payload);

            return ( new AddBalanceRequest($request, new NoFlashHttpValidator()) )->validate();
        }
    }
}
