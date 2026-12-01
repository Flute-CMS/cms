<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Validator;

use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Validator\Fixtures\NoFlashConditionalValidator;

final class ValidatorConditionalRequiredTest extends FluteTestCase
{
    public function test_required_with_all_marks_specific_wildcard_attribute_when_related_fields_are_filled(): void
    {
        $validator = new NoFlashConditionalValidator();

        $valid = $validator->validate(
            [
                'users' => [
                    ['email' => 'alice@example.com', 'phone' => '+100000000', 'password' => ''],
                    ['email' => 'bob@example.com', 'phone' => '', 'password' => ''],
                ],
            ],
            [
                'users.*.password' => 'required-with-all:users.*.email,users.*.phone',
            ],
            [
                'required-with-all' => 'required with all',
            ],
        );

        self::assertFalse($valid);
        $errors = $validator->getErrors()->toArray();

        self::assertArrayHasKey('users.0.password', $errors);
        self::assertArrayNotHasKey('users.*.password', $errors);
        self::assertArrayNotHasKey('users.1.password', $errors);
    }

    public function test_required_with_any_rejects_null_and_empty_string_for_each_real_wildcard_attribute(): void
    {
        $validator = new NoFlashConditionalValidator();

        $valid = $validator->validate(
            [
                'rows' => [
                    ['email' => 'a@example.com', 'username' => null],
                    ['phone' => '+200000000', 'username' => ''],
                    ['email' => '', 'phone' => '', 'username' => ''],
                    ['email' => 'c@example.com', 'username' => 'charlie'],
                ],
            ],
            [
                'rows.*.username' => 'required-with-any:rows.*.email,rows.*.phone',
            ],
            [
                'required-with-any' => 'required with any',
            ],
        );

        self::assertFalse($valid);
        $errors = $validator->getErrors()->toArray();

        self::assertArrayHasKey('rows.0.username', $errors);
        self::assertArrayHasKey('rows.1.username', $errors);
        self::assertArrayNotHasKey('rows.2.username', $errors);
        self::assertArrayNotHasKey('rows.3.username', $errors);
        self::assertArrayNotHasKey('rows.*.username', $errors);
    }

    public function test_conditional_required_handles_missing_target_field_without_crashing(): void
    {
        $validator = new NoFlashConditionalValidator();

        $valid = $validator->validate(
            [
                'items' => [
                    ['sku' => 'abc'],
                    ['sku' => ''],
                ],
            ],
            [
                'items.*.title' => 'required-with-any:items.*.sku,items.*.barcode',
            ],
            [
                'required-with-any' => 'required with any',
            ],
        );

        self::assertFalse($valid);
        $errors = $validator->getErrors()->toArray();

        self::assertArrayHasKey('items.0.title', $errors);
        self::assertArrayNotHasKey('items.*.title', $errors);
    }
}
