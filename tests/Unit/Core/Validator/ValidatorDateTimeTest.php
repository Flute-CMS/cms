<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Validator;

use Flute\Core\Validator\FluteValidator;
use Flute\Tests\Support\FluteTestCase;

final class ValidatorDateTimeTest extends FluteTestCase
{
    public function test_after_accepts_literal_dates_and_rejects_equal_or_earlier_values(): void
    {
        $validator = new NoFlashDateTimeValidator();

        self::assertTrue($validator->validate(
            [
                'publish_at' => '2026-05-22',
            ],
            [
                'publish_at' => 'after:2026-05-21',
            ],
            ['after' => 'must be after'],
        ));

        self::assertFalse($validator->validate(
            [
                'publish_at' => '2026-05-21',
            ],
            [
                'publish_at' => 'after:2026-05-21',
            ],
            ['after' => 'must be after'],
        ));
        self::assertTrue($validator->getErrors()->has('publish_at'));
    }

    public function test_after_accepts_other_field_name_as_comparison_value(): void
    {
        $validator = new NoFlashDateTimeValidator();

        self::assertTrue($validator->validate(
            [
                'start_at' => '2026-05-21 10:00:00',
                'end_at' => '2026-05-21 10:00:01',
            ],
            [
                'end_at' => 'after:start_at',
            ],
            ['after' => 'must be after'],
        ));

        self::assertFalse($validator->validate(
            [
                'start_at' => '2026-05-21 10:00:00',
                'end_at' => '2026-05-21 09:59:59',
            ],
            [
                'end_at' => 'after:start_at',
            ],
            ['after' => 'must be after'],
        ));
    }
}

final class NoFlashDateTimeValidator extends FluteValidator
{
    public function flashErrors(): void
    {
    }
}
