<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form\Fields;

use Flute\Admin\UI\Form\Field;

/**
 * Chips of the admin's own values, posted as one comma-separated text `name`; works without JS.
 */
final class ValueList extends Field
{
    public function fieldType(): string
    {
        return 'field-list';
    }

    /**
     * Posted text or list to its values in typed order, without blanks or repeats; numbers as int/float.
     * The second element is why the post is refused, else null.
     *
     * @param array<string, mixed> $props the field's props: type, min, max, maxItems
     * @return array{0: list<int|float|string>, 1: ?string}
     */
    public static function parse(mixed $raw, array $props): array
    {
        $items = is_array($raw)
            ? array_map(static fn(mixed $v): string => is_scalar($v) ? (string) $v : '', $raw)
            : preg_split('/[,;\n]+/', is_scalar($raw) ? (string) $raw : '');
        $numbers = ( $props['type'] ?? 'text' ) === 'number';
        $min = $props['min'] ?? null;
        $max = $props['max'] ?? null;
        $out = [];

        foreach ($items === false ? [] : $items as $item) {
            $item = trim($item);
            if ($item === '') {
                continue;
            }
            if ($numbers) {
                if (!is_numeric($item)) {
                    return [[], self::refusal('number', ['value' => $item])];
                }
                $item = filter_var($item, FILTER_VALIDATE_INT) !== false ? (int) $item : (float) $item;
                if (is_numeric($min) && $item < $min || is_numeric($max) && $item > $max) {
                    return [[], self::refusal('range', ['value' => $item, 'min' => $min ?? '…', 'max' => $max ?? '…'])];
                }
            }
            if (!in_array($item, $out, true)) {
                $out[] = $item;
            }
        }

        $limit = $props['maxItems'] ?? null;
        if (is_int($limit) && count($out) > $limit) {
            return [[], self::refusal('count', ['count' => $limit])];
        }

        return [$out, null];
    }

    /** @param array<string, mixed> $replace */
    private static function refusal(string $key, array $replace): string
    {
        return function_exists('__') ? (string) __('validator.list.' . $key, $replace) : 'validator.list.' . $key;
    }
}
