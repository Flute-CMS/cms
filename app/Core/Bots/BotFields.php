<?php

declare(strict_types = 1);

namespace Flute\Core\Bots;

use Flute\Core\Surfaces\Values\Field;
use Flute\Core\UI\Duration;

/**
 * Form answers as the bots carry them (one string per field) and back. A multi field travels as its option keys
 * joined by commas (`#N` = every option of the N-th group), a term as text: "30d", "2w", "12h", "0" = forever,
 * a bare number = days.
 */
final class BotFields
{
    public const SEPARATOR = ',';

    /** Unit prefixes, checked in this order: "mo" before "m", "сут" before "с". */
    private const UNITS = [
        'mo' => 2592000,
        'мес' => 2592000,
        'міс' => 2592000,
        'm' => 60,
        'мин' => 60,
        'хв' => 60,
        'сут' => 86400,
        's' => 1,
        'с' => 1,
        'h' => 3600,
        'ч' => 3600,
        'd' => 86400,
        'д' => 86400,
        'w' => 604800,
        'н' => 604800,
        'т' => 604800,
    ];

    private const FOREVER = ['0', 'forever', 'навсегда', 'назавжди'];

    /**
     * Bot answers as `Field::check()` and a quick action's request read them: a multi field becomes a list,
     * a term becomes seconds. Only the fields' own keys come back.
     *
     * @param list<Field> $fields
     * @param array<string, string> $args
     * @return array<string, mixed>
     */
    public static function input(array $fields, array $args): array
    {
        $input = [];
        foreach ($fields as $field) {
            $raw = $args[$field->name] ?? null;
            if ($raw === null) {
                continue;
            }
            if ($field->type === Field::MULTI) {
                $input[$field->name] = self::keys($field, $raw);
            } elseif ($field->type === Field::DURATION) {
                $seconds = self::seconds($raw);
                $input[$field->name] = $seconds === null ? $raw : (string) $seconds;
                if ($seconds === 0) {
                    $input[$field->name . '_unit'] = Duration::FOREVER;
                }
            } else {
                $input[$field->name] = $raw;
            }
        }

        return $input;
    }

    /**
     * `Field::check()` over bot answers; a term that reads as nothing is an error, not a skipped field.
     *
     * @param list<Field> $fields
     * @param array<string, string> $args
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    public static function check(array $fields, array $args): array
    {
        [$values, $errors] = Field::check($fields, self::input($fields, $args) + $args);
        foreach ($fields as $field) {
            $raw = trim($args[$field->name] ?? '');
            if (
                $field->type === Field::DURATION
                && $raw !== ''
                && self::seconds($raw) === null
                && $field->asked($args)
            ) {
                $errors[$field->name] = (string) __('bots.form.term_bad');
            }
        }

        return [$values, $errors];
    }

    /** A checked value as a bot carries it on. */
    public static function answer(Field $field, mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? '1' : '0',
            is_array($value) => implode(self::SEPARATOR, array_map(strval(...), $value)),
            $field->type === Field::DURATION && is_int($value) => $value === 0 ? '0' : $value . 's',
            default => (string) $value,
        };
    }

    /**
     * A field as plain values, for state kept in the cache.
     *
     * @return array<string, mixed>
     */
    public static function flat(Field $field): array
    {
        return [
            'name' => $field->name,
            'label' => $field->label,
            'type' => $field->type,
            'required' => $field->required,
            'value' => $field->value,
            'options' => $field->options,
            'max' => $field->max,
            'description' => $field->description,
            'showIf' => $field->showIf,
            'groups' => $field->groups,
        ];
    }

    /** A field back from {@see flat()}; null when the stored values no longer make one. */
    public static function field(mixed $flat): ?Field
    {
        if (!is_array($flat)) {
            return null;
        }

        try {
            return new Field(...$flat);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Seconds of a typed term; 0 = forever, null = not a term. */
    public static function seconds(string $term): ?int
    {
        $term = mb_strtolower(trim($term));
        if (in_array($term, self::FOREVER, true)) {
            return 0;
        }
        if (preg_match('/\A(\d{1,10})\s*(\p{L}*)\.?\z/u', $term, $m) !== 1 || (int) $m[1] === 0) {
            return null;
        }
        if ($m[2] === '') {
            return (int) $m[1] * self::UNITS['d'];
        }
        foreach (self::UNITS as $prefix => $size) {
            if (str_starts_with($m[2], $prefix)) {
                return (int) $m[1] * $size;
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function keys(Field $field, string $raw): array
    {
        $headings = array_keys($field->groups);
        $keys = [];
        foreach (explode(self::SEPARATOR, $raw) as $key) {
            $key = trim($key);
            $group = str_starts_with($key, '#') ? $headings[(int) substr($key, 1)] ?? null : null;
            array_push(
                $keys,
                ...$group !== null ? array_map(strval(...), $field->groups[$group]) : ( $key === '' ? [] : [$key] ),
            );
        }

        return array_values(array_unique($keys));
    }
}
