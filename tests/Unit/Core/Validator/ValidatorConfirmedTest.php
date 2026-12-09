<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Validator;

use Flute\Core\Validator\FluteValidator;
use Flute\Tests\Support\FluteTestCase;

final class ValidatorConfirmedTest extends FluteTestCase
{
    public function test_a_mismatch_is_reported_on_the_repeat_field_with_the_message_of_the_checked_one(): void
    {
        $validator = new class extends FluteValidator {
            public function flashErrors(): void
            {
            }
        };

        self::assertFalse($validator->validate(
            ['password' => 'one-secret', 'password_confirmation' => 'other-secret'],
            ['password' => 'confirmed'],
            ['password.confirmed' => 'no match'],
        ));

        $errors = $validator->getErrors()->toArray();
        self::assertSame(['no match'], $errors['password_confirmation'] ?? null);
        self::assertArrayNotHasKey('password', $errors);
    }
}
