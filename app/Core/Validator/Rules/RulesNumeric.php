<?php

declare(strict_types = 1);

namespace Flute\Core\Validator\Rules;

use Flute\Core\Validator\FluteValidator;

trait RulesNumeric
{
    public static function numeric(FluteValidator $validator, mixed $data, string $pattern, string $rule): void
    {
        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (is_numeric($value)) {
                continue;
            }

            $validator->addError($attribute, $rule);
        }
    }

    public static function integer(FluteValidator $validator, mixed $data, string $pattern, string $rule): void
    {
        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (is_int($value)) {
                continue;
            }

            if (is_string($value) && preg_match('/^-?\d+$/', $value)) {
                continue;
            }

            $validator->addError($attribute, $rule);
        }
    }

    public static function min(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        $min = $parameters[0];

        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (null === $value || $value != '0' && empty($value)) {
                continue;
            }

            if (is_numeric($value) && is_numeric($min) && (float) $value >= (float) $min) {
                continue;
            }

            $validator->addError($attribute, $rule, [':min' => $min]);
        }
    }

    public static function max(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        $max = $parameters[0];

        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (null === $value || $value != '0' && empty($value)) {
                continue;
            }

            if (is_numeric($value) && is_numeric($max) && (float) $value <= (float) $max) {
                continue;
            }

            $validator->addError($attribute, $rule, [':max' => $max]);
        }
    }

    public static function greaterThan(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        $lowerBound = is_numeric($parameters[0]) ? $parameters[0] : FluteValidator::getValue($data, $parameters[0]);
        if (null === $lowerBound) {
            return;
        }
        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (null === $value || $value != '0' && empty($value)) {
                continue;
            }
            if (is_numeric($value) && is_numeric($lowerBound) && (float) $value > (float) $lowerBound) {
                continue;
            }
            $validator->addError($attribute, $rule, [
                ':value' => is_scalar($value) ? $value : '',
                ':field' => $parameters[0],
            ]);
        }
    }

    public static function lessThan(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        $upperBound = is_numeric($parameters[0]) ? $parameters[0] : FluteValidator::getValue($data, $parameters[0]);
        if (null === $upperBound) {
            return;
        }
        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (null === $value || $value != '0' && empty($value)) {
                continue;
            }
            if (is_numeric($value) && is_numeric($upperBound) && (float) $value < (float) $upperBound) {
                continue;
            }

            $validator->addError($attribute, $rule, [
                ':value' => is_scalar($value) ? $value : '',
                ':field' => $parameters[0],
            ]);
        }
    }
}
