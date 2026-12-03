<?php

declare(strict_types = 1);

namespace Flute\Core\Validator\Rules;

use Flute\Core\Validator\FluteValidator;

trait RulesArray
{
    public static function arrayRule(FluteValidator $validator, mixed $data, string $pattern, string $rule): void
    {
        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (is_array($value)) {
                continue;
            }

            $validator->addError($attribute, $rule);
        }
    }

    public static function minArrCount(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        $min = $parameters[0];

        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (null === $value) {
                continue;
            }

            if (is_countable($value) && count($value) >= $min) {
                continue;
            }

            $validator->addError($attribute, $rule, [':min' => $min]);
        }
    }

    public static function maxArrCount(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        $max = $parameters[0];

        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (null === $value) {
                continue;
            }

            if (is_countable($value) && count($value) <= $max) {
                continue;
            }

            $validator->addError($attribute, $rule, [':max' => $max]);
        }
    }
}
