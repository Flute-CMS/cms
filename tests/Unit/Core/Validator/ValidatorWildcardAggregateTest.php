<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Validator;

use Flute\Core\Validator\FluteValidator;
use Flute\Tests\Support\FluteTestCase;

final class ValidatorWildcardAggregateTest extends FluteTestCase
{
    public function test_string_length_rules_continue_after_first_valid_wildcard_value(): void
    {
        $validator = new NoFlashWildcardValidator();

        $valid = $validator->validate(
            [
                'users' => [
                    ['name' => 'Alice'],
                    ['name' => 'Bo'],
                ],
            ],
            [
                'users.*.name' => 'min-str-len:3',
            ],
            ['min-str-len' => 'too short'],
        );

        self::assertFalse($valid);
        self::assertTrue($validator->getErrors()->has('users.1.name'));
        self::assertFalse($validator->getErrors()->has('users.0.name'));
    }

    public function test_numeric_rules_continue_after_first_valid_wildcard_value(): void
    {
        $validator = new NoFlashWildcardValidator();

        $valid = $validator->validate(
            [
                'items' => [
                    ['qty' => 5],
                    ['qty' => 0],
                ],
            ],
            [
                'items.*.qty' => 'min:1',
            ],
            ['min' => 'too low'],
        );

        self::assertFalse($valid);
        self::assertTrue($validator->getErrors()->has('items.1.qty'));
    }

    public function test_array_count_rules_continue_after_first_valid_wildcard_value(): void
    {
        $validator = new NoFlashWildcardValidator();

        $valid = $validator->validate(
            [
                'items' => [
                    ['tags' => ['a', 'b']],
                    ['tags' => []],
                ],
            ],
            [
                'items.*.tags' => 'min-arr-count:2',
            ],
            ['min-arr-count' => 'too few'],
        );

        self::assertFalse($valid);
        self::assertTrue($validator->getErrors()->has('items.1.tags'));
    }
}

final class NoFlashWildcardValidator extends FluteValidator
{
    public function flashErrors(): void
    {
    }
}
