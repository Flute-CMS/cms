<?php

declare(strict_types = 1);

namespace Flute\Core\Validator\Rules;

use DateTime;
use Flute\Core\Validator\FluteValidator;
use Throwable;

trait RulesDateTime
{
    public static function timezone(FluteValidator $validator, mixed $data, string $pattern, string $rule): void
    {
        $validTimezones = timezone_identifiers_list();

        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (!is_string($value)) {
                $validator->addError($attribute, $rule);

                continue;
            }

            if (in_array($value, $validTimezones, true)) {
                continue;
            }

            $validator->addError($attribute, $rule);
        }
    }

    public static function date(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        $format = !empty($parameters[0]) ? $parameters[0] : 'Y-m-d';
        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (null === $value || empty($value)) {
                continue;
            }
            $d = DateTime::createFromFormat($format, (string) $value);
            if ($d && $d->format($format) == $value) {
                continue;
            }

            $validator->addError($attribute, $rule, [':format' => $format]);
        }
    }

    public static function datetime(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        $format = !empty($parameters[0]) ? $parameters[0] : null;

        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (is_null($value) || $value === '') {
                continue;
            }

            if ($format) {
                $dateTime = DateTime::createFromFormat($format, (string) $value);
                $errors = DateTime::getLastErrors();

                if (!$dateTime || $errors !== false && ( $errors['error_count'] > 0 || $errors['warning_count'] > 0 )) {
                    $validator->addError($attribute, $rule, [':format' => $format]);
                }
            } else {
                try {
                    new DateTime((string) $value);
                } catch (Throwable) {
                    $validator->addError($attribute, $rule);
                }
            }
        }
    }

    public static function after(
        FluteValidator $validator,
        mixed $data,
        string $pattern,
        string $rule,
        array $parameters,
    ): void {
        $comparison = $parameters[0];

        foreach (FluteValidator::getValues($data, $pattern) as $attribute => $value) {
            if (is_null($value) || empty($value)) {
                continue;
            }

            $compareValue = FluteValidator::getValue($data, $comparison);
            $compareInput = is_null($compareValue) || $compareValue === '' ? $comparison : $compareValue;

            try {
                $compareDate = \Carbon\Carbon::parse($compareInput);
                $currentDate = \Carbon\Carbon::parse($value);

                if ($currentDate->lte($compareDate)) {
                    $validator->addError($attribute, $rule, [
                        ':date' => $comparison,
                    ]);
                }
            } catch (Throwable $e) {
                if (is_debug()) {
                    throw $e;
                }

                $validator->addError($attribute, $rule, [
                    ':date' => $comparison,
                ]);
            }
        }
    }
}
