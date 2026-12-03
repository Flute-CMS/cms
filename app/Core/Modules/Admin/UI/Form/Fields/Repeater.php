<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form\Fields;

use Flute\Admin\UI\Form\Field;
use Flute\Core\Localization\LocaleText;

/**
 * Repeating rows of typed columns (settings control `repeater`); see parse() for the posted shape.
 */
final class Repeater extends Field
{
    private const TYPES = ['text', 'number', 'select', 'switch'];

    public function fieldType(): string
    {
        return 'field-repeater';
    }

    /**
     * Posted rows (or JSON) to stored rows; blank rows dropped. Idempotent: running it on its own output changes nothing.
     * Posted shape: `name[i][column]` (translatable: `name[i][column][locale]`), `name[i][_order]` and `name__present`.
     * The second element is why the post is refused, else null; a translatable cell is read with text().
     *
     * @param array<string, mixed> $props the field's props: columns, maxRows
     * @return array{0: list<array<string, mixed>>, 1: ?string}
     */
    public static function parse(mixed $raw, array $props): array
    {
        if (is_string($raw)) {
            $raw = trim($raw) === '' ? [] : json_decode($raw, true);
        }
        if (!is_array($raw)) {
            return [[], self::refusal('shape', [])];
        }

        $posted = [];
        foreach (array_values($raw) as $i => $row) {
            if (!is_array($row)) {
                return [[], self::refusal('shape', [])];
            }
            $posted[] = [is_numeric($row['_order'] ?? null) ? (float) $row['_order'] : $i + 1, $row];
        }
        usort($posted, static fn(array $a, array $b): int => $a[0] <=> $b[0]);

        $columns = self::columns($props);
        $out = [];
        $seen = [];
        foreach ($posted as [, $row]) {
            if (self::blank($row, $columns)) {
                continue;
            }
            $n = count($out) + 1;
            $stored = [];
            foreach ($columns as $column) {
                [$value, $why] = self::cell($row[$column['key']] ?? null, $column, $n);
                if ($why !== null) {
                    return [[], $why];
                }
                if (!empty($column['unique']) && is_scalar($value) && $value !== '') {
                    $id = mb_strtolower((string) $value);
                    if (isset($seen[$column['key']][$id])) {
                        return [[], self::refusal('unique', self::at($n, $column, ['value' => $value]))];
                    }
                    $seen[$column['key']][$id] = true;
                }
                $stored[$column['key']] = $value;
            }
            $out[] = $stored;
        }

        $limit = $props['maxRows'] ?? null;
        if (is_int($limit) && count($out) > $limit) {
            return [[], self::refusal('count', ['count' => $limit])];
        }

        return [$out, null];
    }

    /** A stored translatable cell in `$locale` (default: the visitor's), falling back as site texts do. */
    public static function text(mixed $cell, ?string $locale = null): string
    {
        return LocaleText::pick(LocaleText::toMap($cell), $locale);
    }

    /**
     * @param array<string, mixed> $props
     * @return list<array<string, mixed>> columns with a key and a known type
     */
    public static function columns(array $props): array
    {
        $columns = [];
        foreach (is_array($props['columns'] ?? null) ? $props['columns'] : [] as $column) {
            if (!is_array($column) || !is_string($column['key'] ?? null) || $column['key'] === '') {
                continue;
            }
            $column['type'] = in_array($column['type'] ?? 'text', self::TYPES, true)
                ? $column['type'] ?? 'text'
                : 'text';
            $columns[] = $column;
        }

        return $columns;
    }

    /** @param list<array<string, mixed>> $columns */
    private static function blank(array $row, array $columns): bool
    {
        foreach ($columns as $column) {
            if ($column['type'] === 'switch' || $column['type'] === 'select') {
                continue;
            }
            $cell = $row[$column['key']] ?? null;
            $cells = is_array($cell) ? $cell : [$cell];
            foreach ($cells as $text) {
                if (is_scalar($text) && trim((string) $text) !== '') {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $column
     * @return array{0: mixed, 1: ?string}
     */
    private static function cell(mixed $value, array $column, int $row): array
    {
        $required = !empty($column['required']);

        if ($column['type'] === 'switch') {
            return [filter_var(is_scalar($value) ? $value : false, FILTER_VALIDATE_BOOLEAN), null];
        }

        if ($column['type'] === 'select') {
            $options = array_map('strval', array_keys(is_array($column['options'] ?? null) ? $column['options'] : []));
            $text = is_scalar($value) ? trim((string) $value) : '';
            if ($text === '') {
                $text = (string) ( $column['default'] ?? $options[0] ?? '' );
            }

            return (
                in_array($text, $options, true)
                    ? [$text, null]
                    : [null, self::refusal('option', self::at($row, $column, ['value' => $text]))]
            );
        }

        if ($column['type'] === 'number') {
            $text = is_scalar($value) ? trim((string) $value) : '';
            if ($text === '') {
                return $required ? [null, self::refusal('required', self::at($row, $column))] : [null, null];
            }
            if (!is_numeric($text)) {
                return [null, self::refusal('number', self::at($row, $column, ['value' => $text]))];
            }
            $number = filter_var($text, FILTER_VALIDATE_INT) !== false ? (int) $text : (float) $text;
            $min = $column['min'] ?? null;
            $max = $column['max'] ?? null;
            if (is_numeric($min) && $number < $min || is_numeric($max) && $number > $max) {
                return [null, self::refusal('range', self::at($row, $column, [
                        'min' => $min ?? '…',
                        'max' => $max ?? '…',
                    ]))];
            }

            return [$number, null];
        }

        if (!empty($column['translatable'])) {
            $map = LocaleText::merge([], is_array($value) ? $value : ( is_scalar($value) ? (string) $value : '' ));
            $texts = $map;
        } else {
            $map = null;
            $texts = [is_scalar($value) ? trim((string) $value) : ''];
        }
        $texts = array_filter($texts, static fn(string $t): bool => $t !== '');
        if ($texts === []) {
            return $required ? [null, self::refusal('required', self::at($row, $column))] : ['', null];
        }
        $long = is_int($column['maxlength'] ?? null) ? $column['maxlength'] : 255;
        foreach ($texts as $text) {
            if (mb_strlen($text) > $long) {
                return [null, self::refusal('length', self::at($row, $column, ['max' => $long]))];
            }
            $pattern = $column['pattern'] ?? null;
            if (is_string($pattern) && preg_match($pattern, $text) !== 1) {
                return [null, self::refusal('pattern', self::at($row, $column, ['value' => $text]))];
            }
        }

        if ($map === null) {
            return [reset($texts), null];
        }
        $default = LocaleText::defaultLocale();

        return [count($map) === 1 && isset($map[$default]) ? $map[$default] : $map, null];
    }

    /**
     * @param array<string, mixed> $column
     * @param array<string, mixed> $more
     * @return array<string, mixed>
     */
    private static function at(int $row, array $column, array $more = []): array
    {
        $label = (string) ( $column['label'] ?? $column['key'] );

        return ['row' => $row, 'column' => function_exists('__') ? (string) __($label) : $label] + $more;
    }

    /** @param array<string, mixed> $replace */
    private static function refusal(string $key, array $replace): string
    {
        return function_exists('__') ? (string) __('validator.rows.' . $key, $replace) : 'validator.rows.' . $key;
    }
}
