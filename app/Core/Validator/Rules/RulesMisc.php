<?php

declare(strict_types = 1);

namespace Flute\Core\Validator\Rules;

use Flute\Core\Validator\FluteValidator;
use Illuminate\Support\Arr;

trait RulesMisc
{
    /** A marker: {@see FluteValidator::validate()} skips the field's rules when it is null or absent. */
    public static function nullable(FluteValidator $validator, mixed $data, string $pattern, string $rule): void
    {
    }

    public static function confirmed(FluteValidator $validator, mixed $data, string $pattern, string $rule): void
    {
        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (null === $value) {
                continue;
            }

            $confirmationAttribute = $attribute . '_confirmation';
            $confirmationValue = Arr::get($data, $confirmationAttribute);

            if ($confirmationValue === null || $confirmationValue !== $value) {
                // Shown under the repeat field: that is the one to retype.
                $validator->addError(
                    $attribute,
                    $rule,
                    [':confirmation_field' => $confirmationAttribute],
                    $confirmationAttribute,
                );
            }
        }
    }
}
