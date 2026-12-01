<?php

declare(strict_types = 1);

namespace Flute\Core\Validator\Rules;

use Flute\Core\Validator\FluteValidator;

trait RulesString
{
    public static function string(FluteValidator $validator, mixed $data, string $pattern, string $rule): void
    {
        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (is_string($value)) {
                continue;
            }

            $validator->addError($attribute, $rule);
        }
    }

    public static function alpha(FluteValidator $validator, mixed $data, string $pattern, string $rule): void
    {
        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (null === $value || empty($value)) {
                continue;
            }
            if (
                is_scalar($value)
                && preg_match('/^([a-zÀÁÂÃÄÅÇÈÉÊËÌÍÎÏÒÓÔÕÖßÙÚÛÜÝàáâãäåçèéêëìíîïðòóôõöùúûüýÿ])+$/i', (string) $value)
                    === 1
            ) {
                continue;
            }

            $validator->addError($attribute, $rule);
        }
    }

    public static function alphaNumeric(FluteValidator $validator, mixed $data, string $pattern, string $rule): void
    {
        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (null === $value || empty($value)) {
                continue;
            }
            if (
                is_scalar($value)
                && preg_match('/^([a-z0-9ÀÁÂÃÄÅÇÈÉÊËÌÍÎÏÒÓÔÕÖßÙÚÛÜÝàáâãäåçèéêëìíîïðòóôõöùúûüýÿ])+$/i', (string) $value)
                    === 1
            ) {
                continue;
            }

            $validator->addError($attribute, $rule);
        }
    }

    public static function minStrLen(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        $min = $parameters[0];

        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (null === $value || empty($value)) {
                continue;
            }

            if (is_scalar($value) && mb_strlen((string) $value) >= $min) {
                continue;
            }

            $validator->addError($attribute, $rule, [':min' => $min]);
        }
    }

    public static function maxStrLen(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        $max = $parameters[0];

        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (null === $value || empty($value)) {
                continue;
            }

            if (is_scalar($value) && mb_strlen((string) $value) <= $max) {
                continue;
            }

            $validator->addError($attribute, $rule, [':max' => $max]);
        }
    }

    public static function strLen(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        $length = $parameters[0];

        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (null === $value || empty($value)) {
                continue;
            }
            if (is_scalar($value) && mb_strlen((string) $value) === (int) $length) {
                continue;
            }

            $validator->addError($attribute, $rule, [':length' => $length]);
        }
    }

    public static function humanName(FluteValidator $validator, mixed $data, string $pattern, string $rule): void
    {
        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (null === $value || empty($value)) {
                continue;
            }
            if (is_scalar($value) && preg_match('/^([\p{L}\p{N} _\'.-])+$/u', (string) $value) === 1) {
                continue;
            }

            $validator->addError($attribute, $rule);
        }
    }

    public static function contains(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (null === $value || empty($value)) {
                continue;
            }
            if (is_array($value) && count($parameters) == count(array_intersect($value, $parameters))) {
                continue;
            }

            $validator->addError($attribute, $rule, [':values' => implode(', ', $parameters)]);
        }
    }

    public static function containsOnly(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (null === $value || empty($value)) {
                continue;
            }
            if (is_array($value) && count($value) == count(array_intersect($value, $parameters))) {
                continue;
            }

            $validator->addError($attribute, $rule, [':values' => implode(', ', $parameters)]);
        }
    }
}
