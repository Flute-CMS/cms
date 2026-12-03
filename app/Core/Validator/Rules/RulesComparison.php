<?php

declare(strict_types = 1);

namespace Flute\Core\Validator\Rules;

use Closure;
use Flute\Core\Validator\FluteValidator;
use Flute\Core\Validator\Support\ValidatorStr;
use Illuminate\Support\Arr;

trait RulesComparison
{
    public static function equals(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        static::compareWithField($validator, $data, $pattern, $rule, $parameters, static fn($a, $b): bool => $a == $b);
    }

    public static function notEquals(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        static::compareWithField($validator, $data, $pattern, $rule, $parameters, static fn($a, $b): bool => $a != $b);
    }

    public static function identical(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        static::compareWithField($validator, $data, $pattern, $rule, $parameters, static fn($a, $b): bool => $a === $b);
    }

    public static function notIdentical(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        static::compareWithField($validator, $data, $pattern, $rule, $parameters, static fn($a, $b): bool => $a !== $b);
    }

    public static function in(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (null === $value) {
                continue;
            }
            if (
                is_scalar($value)
                && in_array(is_bool($value) ? (string) (int) $value : (string) $value, $parameters, true)
            ) {
                continue;
            }

            $validator->addError($attribute, $rule, ['%values' => implode(', ', $parameters)]);
        }
    }

    public static function notIn(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (null === $value) {
                continue;
            }
            if (
                !is_scalar($value)
                || !in_array(is_bool($value) ? (string) (int) $value : (string) $value, $parameters, true)
            ) {
                continue;
            }

            $validator->addError($attribute, $rule, ['%values' => implode(', ', $parameters)]);
        }
    }

    public static function is(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        $types = ['array', 'bool', 'countable', 'float', 'int', 'integer', 'iterable', 'numeric', 'scalar', 'string'];
        if (!in_array($parameters[0], $types, true)) {
            $validator->unknownRule('is:' . $parameters[0]);

            return;
        }
        $is_a_func = 'is_' . $parameters[0];

        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (null === $value) {
                continue;
            }
            if (call_user_func($is_a_func, $value)) {
                continue;
            }

            $validator->addError($attribute, $rule, [':type' => $parameters[0]]);
        }
    }

    /**
     * @param Closure(mixed, mixed): bool $passes
     */
    protected static function compareWithField(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
        Closure $passes,
    ): void {
        $field = $parameters[0];
        $overlap = ValidatorStr::wildOverlap($field, $pattern);

        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            $fieldAttribute = ValidatorStr::relatedAttribute($overlap, $attribute, $field);

            if ($passes(Arr::get($data, $fieldAttribute), $value)) {
                continue;
            }

            $validator->addError($attribute, $rule, [':field' => $fieldAttribute]);
        }
    }
}
