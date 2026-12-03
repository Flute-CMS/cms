<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Fields;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Support\RichTextSanitizer;
use Flute\Core\Modules\Sections\Support\UrlSanitizer;
use Flute\Core\Support\UrlSupport;

final class SettingsValidator
{
    /** Toggle values treated as on/off. */
    private const TOGGLE_ON = ['1', 'true', 'on', 1, true];
    private const TOGGLE_OFF = ['0', 'false', 'off', 0, false];

    /**
     * Validate settings against the section schema. Unknown keys are dropped;
     * values are sanitized by field type.
     *
     * @param array<Field> $fields
     * @return array<string, mixed> clean settings (strings; repeater — list of rows)
     * @throws SectionDocumentException
     */
    public function validate(array $settings, array $fields): array
    {
        $clean = [];
        /** @var array<string, string> $errors */
        $errors = [];

        foreach ($fields as $field) {
            $key = $field->key();
            $value = $settings[$key] ?? $field->defaultValue();
            if (is_string($value)) {
                $value = trim($value);
            }

            if ($value === null || $value === '') {
                if ($field->isRequired()) {
                    $errors[$key] = 'required';
                } else {
                    $clean[$key] = $this->emptyValue($field);
                }
                continue;
            }

            $before = count($errors);
            $clean[$key] = $this->validateValue($field, $value, $key, $errors);
            if (count($errors) !== $before) {
                unset($clean[$key]);
            }
        }

        if ($errors !== []) {
            throw SectionDocumentException::of($errors, self::limits($errors, $fields));
        }

        return $clean;
    }

    /** Empty value for optional field: repeater — list, others — ''. */
    private function emptyValue(Field $field): string|array
    {
        return $field->type() === Field::REPEATER ? [] : '';
    }

    /**
     * Typed check of a non-empty value; errors written to $errors under $path
     * (repeater subfields — 'key.0.subkey').
     *
     * @param array<string, string> $errors
     */
    private function validateValue(Field $field, mixed $value, string $path, array &$errors): mixed
    {
        switch ($field->type()) {
            case Field::REPEATER:
                return $this->validateRepeater($field, $value, $path, $errors);

            case Field::NUMBER:
                if (!is_int($value) && !( is_string($value) && preg_match('/^-?\d+$/', $value) === 1 )) {
                    $errors[$path] = 'invalid_number';

                    return null;
                }
                $number = (int) $value;
                $min = $field->minValue();
                $max = $field->maxValue();
                if ($min !== null && $number < $min || $max !== null && $number > $max) {
                    $errors[$path] = 'out_of_range';

                    return null;
                }

                return (string) $number;

            case Field::SELECT:
                if (!is_string($value) || !array_key_exists($value, $field->optionsList())) {
                    $errors[$path] = 'invalid_option';

                    return null;
                }

                return $value;

            case Field::TOGGLE:
                if (in_array($value, self::TOGGLE_ON, true)) {
                    return '1';
                }
                if (in_array($value, self::TOGGLE_OFF, true)) {
                    return '';
                }
                $errors[$path] = 'invalid_type';

                return null;

            case Field::COLOR:
                if (!is_string($value) || preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', $value) !== 1) {
                    $errors[$path] = 'invalid_color';

                    return null;
                }

                return strtolower($value);

            case Field::SERVER:
                if (!is_int($value) && !( is_string($value) && preg_match('/^\d+$/', $value) === 1 )) {
                    $errors[$path] = 'invalid_server';

                    return null;
                }
                if ((int) $value < 1) {
                    $errors[$path] = 'invalid_server';

                    return null;
                }

                return (string) (int) $value;

            default:
                return $this->validateString($field, $value, $path, $errors);
        }
    }

    /**
     * String types (text/textarea/richtext/link/image).
     *
     * @param array<string, string> $errors
     */
    private function validateString(Field $field, mixed $value, string $path, array &$errors): mixed
    {
        if (!is_string($value)) {
            $errors[$path] = 'invalid_type';

            return null;
        }

        $maxLength = $field->maxLength();
        if ($maxLength !== null && mb_strlen($value) > $maxLength) {
            $errors[$path] = 'too_long';

            return null;
        }

        switch ($field->type()) {
            case Field::RICHTEXT:
                return RichTextSanitizer::sanitize($value);
            case Field::LINK:
                // The site's one link rule (navbar, footer): a bare domain is stored with `https://`.
                $url =
                    UrlSanitizer::sanitize($value)
                    ?? ( UrlSupport::isLink($value) ? UrlSupport::external($value) ?? trim($value) : null );
                if ($url === null) {
                    $errors[$path] = 'invalid_url';

                    return null;
                }

                return $url;
            case Field::ICON:
                if (preg_match('/^[a-z0-9]+(?:\.[a-z0-9-]+){1,3}$/', $value) !== 1) {
                    $errors[$path] = 'invalid_icon';

                    return null;
                }

                return $value;
            case Field::FILE:
                // Only the id of a file the upload stored; its name and path are never taken from the client.
                if (!\Flute\Core\Modules\Sections\Downloads\PrivateFiles::valid($value)) {
                    $errors[$path] = 'invalid_file';

                    return null;
                }

                return $value;
            case Field::IMAGE:
                // Only a stored asset path (assets/<...>.<ext>); arbitrary
                // URLs and hotlinks forbidden; '..' blocks path-traversal.
                if (
                    str_contains($value, '..')
                    || !preg_match('#^assets/[A-Za-z0-9_\-/\.]+\.(png|jpe?g|gif|webp)$#i', $value)
                ) {
                    $errors[$path] = 'invalid_image';

                    return null;
                }

                return $value;
            default:
                return $value;
        }
    }

    /**
     * Repeater rows: empty form rows are dropped; rest validated against subfields.
     *
     * @param array<string, string> $errors
     */
    private function validateRepeater(Field $field, mixed $value, string $path, array &$errors): mixed
    {
        if (!is_array($value)) {
            $errors[$path] = 'invalid_type';

            return null;
        }

        $cap = self::rowCap($field);
        $rows = array_values($value);
        if (count($rows) > $cap) {
            $errors[$path] = 'too_many';

            return null;
        }

        $cleanRows = [];
        $failed = false;
        foreach ($rows as $i => $row) { // @mago-expect analysis:mixed-assignment — raw form input
            if (!is_array($row)) {
                $errors["{$path}.{$i}"] = 'invalid';
                $failed = true;
                continue;
            }
            if ($this->isEmptyRow($row)) {
                continue; // empty form placeholder — not a data row
            }

            $cleanRow = [];
            foreach ($field->subFields() as $sub) {
                $subPath = "{$path}.{$i}." . $sub->key();
                $subValue = $row[$sub->key()] ?? $sub->defaultValue(); // @mago-expect analysis:mixed-assignment — raw form input
                if (is_string($subValue)) {
                    $subValue = trim($subValue);
                }

                if ($subValue === null || $subValue === '') {
                    if ($sub->isRequired()) {
                        $errors[$subPath] = 'required';
                        $failed = true;
                    } else {
                        $cleanRow[$sub->key()] = $this->emptyValue($sub);
                    }
                    continue;
                }

                $before = count($errors);
                $cleanRow[$sub->key()] = $this->validateValue($sub, $subValue, $subPath, $errors);
                if (count($errors) !== $before) {
                    unset($cleanRow[$sub->key()]);
                    $failed = true;
                }
            }

            if (!$failed) {
                $cleanRows[] = $cleanRow;
            }
        }

        return $failed ? null : $cleanRows;
    }

    /** Repeater row with no filled value. */
    private static function rowCap(Field $field): int
    {
        return min($field->maxLength() ?? Field::REPEATER_DEFAULT_CAP, DocumentNormalizer::MAX_ITEMS);
    }

    /**
     * @param array<string, string> $errors
     * @param array<Field> $fields
     * @return array<string, array{max: int, item?: string}>
     */
    private static function limits(array $errors, array $fields): array
    {
        $limits = [];

        foreach ($fields as $field) {
            if (( $errors[$field->key()] ?? null ) !== 'too_many') {
                continue;
            }

            $item = $field->itemKey();
            $limits[$field->key()] = ['max' => self::rowCap($field)] + ( $item === null ? [] : ['item' => $item] );
        }

        return $limits;
    }

    private function isEmptyRow(array $row): bool
    {
        foreach ($row as $value) { // @mago-expect analysis:mixed-assignment — raw form input
            if (is_string($value) ? trim($value) !== '' : $value !== null && $value !== []) {
                return false;
            }
        }

        return true;
    }
}
