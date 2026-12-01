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
    use Flute\Core\Modules\Profile\Requests\BanUserRequest;
    use Flute\Core\Support\FluteRequest;
    use Flute\Tests\Support\FluteTestCase;
    use Flute\Tests\Unit\Core\Http\Fixtures\NoFlashHttpValidator;

    final class BanUserRequestTest extends FluteTestCase
    {
        public function test_valid_reason_with_null_blocked_until(): void
        {
            $form = $this->makeBan(['reason' => 'Spamming the chat']);

            self::assertSame('Spamming the chat', $form->string('reason'));
            // blocked_until is nullable and absent: accessor falls back to empty.
            self::assertSame('', $form->string('blocked_until'));
            self::assertArrayHasKey('reason', $form->validated());
        }

        public function test_valid_reason_with_blocked_until(): void
        {
            $form = $this->makeBan([
                'reason' => 'Cheating',
                'blocked_until' => '2030-01-01',
            ]);

            self::assertSame('Cheating', $form->string('reason'));
            self::assertSame('2030-01-01', $form->string('blocked_until'));
        }

        public function test_datetime_local_blocked_until_is_rejected_by_date_rule(): void
        {
            // 'date' (Y-m-d) rejects the datetime-local 'Y-m-d\TH:i' shape.
            // accept the datetime-local 'Y-m-d\TH:i' shape. Behavior preserved
            // verbatim from the pre-migration inline rules.
            $form = new BanUserRequest(FluteRequest::create('/api/profile/1/ban', 'POST', [
                'reason' => 'Cheating',
                'blocked_until' => '2030-01-01T12:00',
            ]), new NoFlashHttpValidator());

            try {
                $form->validate();
                self::fail('Expected ValidationException for datetime-local blocked_until.');
            } catch (ValidationException $exception) {
                self::assertArrayHasKey('blocked_until', $exception->getErrors());
            }
        }

        public function test_missing_reason_throws_validation_exception_keyed_reason(): void
        {
            $form = new BanUserRequest(
                FluteRequest::create('/api/profile/1/ban', 'POST', []),
                new NoFlashHttpValidator(),
            );

            try {
                $form->validate();
                self::fail('Expected ValidationException for missing reason.');
            } catch (ValidationException $exception) {
                self::assertArrayHasKey('reason', $exception->getErrors());
            }
        }

        public function test_reason_exceeding_max_length_is_rejected(): void
        {
            $form = new BanUserRequest(FluteRequest::create('/api/profile/1/ban', 'POST', ['reason' => str_repeat(
                'a',
                501,
            )]), new NoFlashHttpValidator());

            try {
                $form->validate();
                self::fail('Expected ValidationException for reason over max-str-len:500.');
            } catch (ValidationException $exception) {
                self::assertArrayHasKey('reason', $exception->getErrors());
            }
        }

        public function test_unvalidated_keys_do_not_leak_into_validated_data(): void
        {
            $form = $this->makeBan(['reason' => 'ok', 'is_admin' => '1']);

            self::assertArrayHasKey('reason', $form->validated());
            self::assertArrayNotHasKey('is_admin', $form->validated());
        }

        /**
         * @param array<string, mixed> $payload
         */
        private function makeBan(array $payload): BanUserRequest
        {
            $request = FluteRequest::create('/api/profile/1/ban', 'POST', $payload);

            return ( new BanUserRequest($request, new NoFlashHttpValidator()) )->validate();
        }
    }
}
