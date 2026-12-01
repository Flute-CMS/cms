<?php

declare(strict_types = 1);

namespace Flute\Core\Validator\Rules;

use Flute\Core\Validator\DotPattern;
use Flute\Core\Validator\FluteValidator;
use Flute\Core\Validator\Support\ValidatorStr;
use Illuminate\Support\Arr;

trait RulesRequired
{
    public static function present(FluteValidator $validator, mixed $data, string $pattern, string $rule): void
    {
        if (DotPattern::has($data, $pattern, $validator::WILD)) {
            return;
        }

        $validator->addError($pattern, $rule);
    }

    public static function required(FluteValidator $validator, mixed $data, string $pattern, string $rule): void
    {
        if (!DotPattern::has($data, $pattern, $validator::WILD)) {
            $validator->addError($pattern, $rule);

            return;
        }

        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (is_object($value) && method_exists($value, 'getError')) {
                if ($value->getError() === UPLOAD_ERR_NO_FILE) {
                    $validator->addError($attribute, $rule);
                } elseif ($value->getError() !== UPLOAD_ERR_OK) {
                    $validator->addError($attribute, $rule);
                }

                continue;
            }

            if (static::isFilled($value)) {
                continue;
            }

            $validator->addError($attribute, $rule);
        }
    }

    public static function requiredIf(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        $field = $parameters[0];
        $values = array_values(array_slice($parameters, 1));
        $overlap = ValidatorStr::wildOverlap($field, $pattern);

        if (!DotPattern::has($data, $pattern, $validator::WILD)) {
            foreach (FluteValidator::getValues($data, $field) as $fieldAttribute => $fieldValue) {
                if (null === $fieldValue || !self::listed($fieldValue, $values)) {
                    continue;
                }

                $attribute = ValidatorStr::relatedAttribute($overlap, $fieldAttribute, $pattern);
                $validator->addError($attribute, $rule, [
                    ':field' => $fieldAttribute,
                    '%value' => implode(',', $values),
                ]);
            }

            return;
        }

        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            $fieldAttribute = ValidatorStr::relatedAttribute($overlap, $attribute, $field);
            $fieldValue = Arr::get($data, $fieldAttribute);

            if (!static::isFilled($fieldValue) || !self::listed($fieldValue, $values)) {
                continue;
            }

            if (static::isFilled($value)) {
                continue;
            }

            $validator->addError($attribute, $rule, [':field' => $fieldAttribute, '%value' => implode(',', $values)]);
        }
    }

    public static function requiredWith(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        $field = $parameters[0];
        $overlap = ValidatorStr::wildOverlap($field, $pattern);

        if (DotPattern::has($data, $field, $validator::WILD) && !DotPattern::has($data, $pattern, $validator::WILD)) {
            $validator->addError($pattern, $rule, [':field' => $field]);
        }

        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            $fieldAttribute = ValidatorStr::relatedAttribute($overlap, $attribute, $field);
            $fieldValue = Arr::get($data, $fieldAttribute);

            if (!static::isFilled($fieldValue)) {
                continue;
            }
            if (static::isFilled($value)) {
                continue;
            }

            $validator->addError($attribute, $rule, [':field' => $fieldAttribute]);
        }
    }

    public static function requiredWithAll(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        $overlaps = [];
        $longest = 0;
        foreach ($parameters as $k => $field) {
            $overlaps[$k] = ValidatorStr::wildOverlap($field, $pattern);
            if (strlen($overlaps[$k] ?? '') > strlen($overlaps[$longest] ?? '')) {
                $longest = $k;
            }
        }

        if (!DotPattern::has($data, $pattern, $validator::WILD)) {
            $required = false;
            $missingAttribute = $pattern;
            foreach (FluteValidator::getValues($data, $parameters[$longest]) as $attribute => $value) {
                $required = true;
                foreach ($parameters as $k => $field) {
                    $fieldAttribute = ValidatorStr::relatedAttribute($overlaps[$k], $attribute, $field);
                    if (!static::isFilled(Arr::get($data, $fieldAttribute))) {
                        $required = false;

                        break;
                    }
                }
                if ($required) {
                    $missingAttribute = ValidatorStr::relatedAttribute($overlaps[$longest], $attribute, $pattern);

                    break;
                }
            }

            if ($required) {
                $validator->addError($missingAttribute, $rule);
            }

            return;
        }

        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            $required = true;
            foreach ($parameters as $k => $field) {
                $fieldAttribute = ValidatorStr::relatedAttribute($overlaps[$k], $attribute, $field);
                if (!static::isFilled(Arr::get($data, $fieldAttribute))) {
                    $required = false;

                    break;
                }
            }

            if ($required && !static::isFilled($value)) {
                $validator->addError($attribute, $rule);
            }
        }
    }

    public static function requiredWithAny(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        $overlaps = [];
        $longest = 0;
        foreach ($parameters as $k => $field) {
            $overlaps[$k] = ValidatorStr::wildOverlap($field, $pattern);
            if (strlen($overlaps[$k] ?? '') > strlen($overlaps[$longest] ?? '')) {
                $longest = $k;
            }
        }

        if (!DotPattern::has($data, $pattern, $validator::WILD)) {
            $required = false;
            $missingAttribute = $pattern;
            foreach ($parameters as $k => $field) {
                if (!DotPattern::has($data, $field, $validator::WILD)) {
                    continue;
                }

                foreach (FluteValidator::getValues($data, $field) as $attribute => $value) {
                    if (!static::isFilled($value)) {
                        continue;
                    }

                    $required = true;
                    $missingAttribute = ValidatorStr::relatedAttribute($overlaps[$k], $attribute, $pattern);

                    break 2;
                }
            }

            if ($required) {
                $validator->addError($missingAttribute, $rule);
            }

            return;
        }

        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            $required = false;
            foreach ($parameters as $k => $field) {
                $fieldAttribute = ValidatorStr::relatedAttribute($overlaps[$k], $attribute, $field);
                if (static::isFilled(Arr::get($data, $fieldAttribute))) {
                    $required = true;

                    break;
                }
            }

            if ($required && !static::isFilled($value)) {
                $validator->addError($attribute, $rule);
            }
        }
    }

    public static function requiredWithout(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        $field = $parameters[0];
        $overlap = ValidatorStr::wildOverlap($field, $pattern);

        if (!DotPattern::has($data, $field, $validator::WILD) && !DotPattern::has($data, $pattern, $validator::WILD)) {
            $validator->addError($pattern, $rule, [':field' => $field]);
        }

        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (static::isFilled($value)) {
                continue;
            }

            $fieldAttribute = ValidatorStr::relatedAttribute($overlap, $attribute, $field);
            $fieldValue = Arr::get($data, $fieldAttribute);
            if (static::isFilled($fieldValue)) {
                continue;
            }

            $validator->addError($attribute, $rule, [':field' => $fieldAttribute]);
        }
    }

    /** @param list<string> $values */
    private static function listed(mixed $value, array $values): bool
    {
        return is_scalar($value) && in_array(is_bool($value) ? (string) (int) $value : (string) $value, $values, true);
    }

    protected static function isFilled(mixed $value): bool
    {
        if (is_object($value) && method_exists($value, 'getError')) {
            return $value->getError() === UPLOAD_ERR_OK;
        }

        return $value !== null && $value !== '' && !( is_countable($value) && count($value) === 0 );
    }
}
