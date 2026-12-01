<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Exception;

final class FluteExceptionArgFormatter
{
    private const MAX_ARGS = 12;
    private const MAX_STRING = 96;
    private const MAX_ARRAY_ITEMS = 4;
    private const MAX_DEPTH = 2;

    /**
     * @param array<int|string, mixed> $args flattened args from Symfony FlattenException
     * @return list<string>
     */
    public static function format(array $args): array
    {
        $out = [];

        foreach ($args as $arg) {
            if (count($out) >= self::MAX_ARGS) {
                $out[] = '… +' . ( count($args) - self::MAX_ARGS ) . ' more';
                break;
            }

            $out[] = is_array($arg) ? self::formatArg($arg) : (string) $arg;
        }

        return $out;
    }

    /**
     * @param array<int, mixed> $arg tuple [type, value]
     */
    private static function formatArg(array $arg, int $depth = 0): string
    {
        $type = is_string($arg[0] ?? null) ? $arg[0] : 'unknown';
        $value = $arg[1] ?? null;

        return match ($type) {
            'object', 'incomplete-object' => is_string($value) ? $value : 'object',
            'null' => 'null',
            'boolean' => $value ? 'true' : 'false',
            'integer', 'float' => (string) $value,
            'resource' => 'resource',
            'string' => self::formatString((string) $value),
            'array' => self::formatArray(is_array($value) ? $value : [], $depth),
            default => $type,
        };
    }

    private static function formatString(string $value): string
    {
        if (mb_strlen($value) > self::MAX_STRING) {
            $value = mb_substr($value, 0, self::MAX_STRING) . '…';
        }

        return '"' . $value . '"';
    }

    /**
     * @param array<int|string, mixed> $value
     */
    private static function formatArray(array $value, int $depth): string
    {
        if ($value === []) {
            return '[]';
        }

        if ($depth >= self::MAX_DEPTH) {
            return '[… ' . count($value) . ' items]';
        }

        $items = [];
        $shown = 0;

        foreach ($value as $key => $item) {
            if ($shown >= self::MAX_ARRAY_ITEMS) {
                $items[] = '…';
                break;
            }

            $rendered = is_array($item) && is_string($item[0] ?? null)
                ? self::formatArg($item, $depth + 1)
                : get_debug_type($item);
            $items[] = ( is_int($key) ? '' : $key . ' => ' ) . $rendered;
            $shown++;
        }

        return '[' . implode(', ', $items) . ']';
    }
}
