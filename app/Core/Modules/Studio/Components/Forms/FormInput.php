<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Forms;

/**
 * A visitor's answer checked against the form's own fields: unknown names are dropped, each value is held to its
 * field's type, requiredness and length, and all of them together to MAX_TOTAL.
 *
 * @phpstan-import-type Field from FormFields
 */
final class FormInput
{
    public const MAX_TOTAL = 6000;

    /**
     * @param list<Field> $fields
     * @param array<array-key, mixed> $input
     * @return array{values: array<string, string>, errors: array<string, string>, total: bool}
     *         errors = field name => reason (required, unchecked, email, url, tel, number, choice, too_long);
     *         total = the values together are longer than MAX_TOTAL
     */
    public static function check(array $fields, array $input): array
    {
        $values = [];
        $errors = [];

        foreach ($fields as $field) {
            $raw = $input[$field['name']] ?? '';
            $value = is_string($raw) ? trim(str_replace(["\r\n", "\r"], "\n", $raw)) : '';

            if ($field['type'] === 'checkbox') {
                $value = $value === '' ? '' : ( $field['checked'] !== '' ? $field['checked'] : '1' );
            }

            $why = self::refusal($field, $value);

            if ($why !== null) {
                $errors[$field['name']] = $why;

                continue;
            }

            $values[$field['name']] = $value;
        }

        $total = array_sum(array_map(mb_strlen(...), $values)) > self::MAX_TOTAL;

        return ['values' => $values, 'errors' => $errors, 'total' => $total];
    }

    /** @param Field $field */
    private static function refusal(array $field, string $value): ?string
    {
        if ($value === '') {
            return match (true) {
                !$field['required'] => null,
                $field['type'] === 'checkbox' => 'unchecked',
                default => 'required',
            };
        }

        if (mb_strlen($value) > $field['max']) {
            return 'too_long';
        }

        $ok = match ($field['type']) {
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'url' => preg_match('~^https?://[^\s/$.?#][^\s]*$~i', $value) === 1,
            'tel' => preg_match('/^\+?[0-9()\-. ]{3,32}$/', $value) === 1 && preg_match_all('/\d/', $value) >= 3,
            'number' => is_numeric($value),
            'select' => array_key_exists($value, $field['options']),
            default => true,
        };

        return $ok ? null : ( $field['type'] === 'select' ? 'choice' : $field['type'] );
    }
}
