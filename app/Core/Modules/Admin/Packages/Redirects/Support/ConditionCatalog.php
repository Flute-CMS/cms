<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Redirects\Support;

/**
 * Single source of truth for redirect conditions: matchable facts, operators, and type-to-kind/slot mapping.
 *
 * Named slots (`header:X-Real-Ip`) are encoded into the type on purpose: the value must stay the compared value the listener evaluates.
 */
final class ConditionCatalog
{
    /** Kinds that need a slot name next to the compared value. */
    private const NAMED = ['header', 'cookie', 'query'];

    private const KINDS = ['ip', 'referer', 'request_method', 'user_agent', 'lang', 'header', 'cookie', 'query'];

    private const OPERATORS = ['equals', 'not_equals', 'contains', 'not_contains'];

    /**
     * @return array<string, string> kind => translated label
     */
    public static function kinds(): array
    {
        $kinds = [];
        foreach (self::KINDS as $kind) {
            $kinds[$kind] = __('admin-redirects.condition_types.' . $kind);
        }

        return $kinds;
    }

    /**
     * @return array<string, string> operator => translated label
     */
    public static function operators(): array
    {
        $operators = [];
        foreach (self::OPERATORS as $operator) {
            $operators[$operator] = __('admin-redirects.operators.' . $operator);
        }

        return $operators;
    }

    /**
     * @return list<string>
     */
    public static function namedKinds(): array
    {
        return self::NAMED;
    }

    public static function needsName(string $kind): bool
    {
        return in_array($kind, self::NAMED, true);
    }

    /**
     * @return array{0: string, 1: string} kind, slot name ('' when not named)
     */
    public static function split(string $type): array
    {
        $parts = array_pad(explode(':', $type, 2), 2, '');

        return [(string) $parts[0], (string) $parts[1]];
    }

    /**
     * Stored type for an editor row, or null when the row is not usable (unknown kind, or named kind without a slot).
     */
    public static function encode(string $kind, string $name): ?string
    {
        $kind = trim($kind);
        $name = trim($name);

        if (!in_array($kind, self::KINDS, true)) {
            return null;
        }

        if (!self::needsName($kind)) {
            return $kind;
        }

        // A slot name with a colon would re-split into a different kind on read.
        $name = str_replace(':', '', $name);

        return $name === '' ? null : $kind . ':' . $name;
    }

    public static function isOperator(string $operator): bool
    {
        return in_array($operator, self::OPERATORS, true);
    }

    public static function describe(string $type, string $operator, string $value): string
    {
        [$kind, $name] = self::split($type);

        $subject = __('admin-redirects.condition_types.' . $kind);
        if ($subject === 'admin-redirects.condition_types.' . $kind) {
            $subject = $kind;
        }
        if ($name !== '') {
            $subject .= ' ' . $name;
        }

        $verb = self::isOperator($operator) ? __('admin-redirects.operators.' . $operator) : $operator;

        return trim($subject . ' ' . mb_strtolower($verb) . ' ' . $value);
    }
}
