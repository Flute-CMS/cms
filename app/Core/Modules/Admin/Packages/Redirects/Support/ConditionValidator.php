<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Redirects\Support;

/**
 * Sanity checks over a parsed condition tree that the resolver cannot make at request time.
 *
 * Refused at save time: values the request fact can never equal, and groups that contradict themselves (conditions in a group are ANDed).
 */
final class ConditionValidator
{
    private const METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'];

    /** Operators that compare the whole value, so the value must be well-formed. */
    private const EXACT = ['equals', 'not_equals'];

    /**
     * First problem found, or null when the tree is sound.
     *
     * @param list<list<array{type: string, operator: string, value: string}>> $groups
     */
    public static function firstProblem(array $groups): ?string
    {
        foreach ($groups as $conditions) {
            foreach ($conditions as $condition) {
                $message = self::checkValue($condition);

                if ($message !== null) {
                    return $message;
                }
            }

            $message = self::checkContradiction($conditions);

            if ($message !== null) {
                return $message;
            }
        }

        return null;
    }

    /**
     * @param array{type: string, operator: string, value: string} $condition
     */
    private static function checkValue(array $condition): ?string
    {
        if (!in_array($condition['operator'], self::EXACT, true)) {
            return null;
        }

        [$kind] = ConditionCatalog::split($condition['type']);
        $value = $condition['value'];

        $valid = match ($kind) {
            'ip' => filter_var($value, FILTER_VALIDATE_IP) !== false,
            'request_method' => in_array(strtoupper($value), self::METHODS, true),
            'lang' => preg_match('/^[A-Za-z]{2,3}(?:[-_][A-Za-z0-9]{2,4})?$/', $value) === 1,
            default => true,
        };

        if ($valid) {
            return null;
        }

        return (string) __('admin-redirects.messages.condition_value_invalid', [
            'type' => __('admin-redirects.condition_types.' . $kind),
            'value' => $value,
        ]);
    }

    /**
     * Conditions in a group are ANDed, so two exact-equality tests on the same
     * fact with different values can never both hold.
     *
     * @param list<array{type: string, operator: string, value: string}> $conditions
     */
    private static function checkContradiction(array $conditions): ?string
    {
        $seen = [];

        foreach ($conditions as $condition) {
            if ($condition['operator'] !== 'equals') {
                continue;
            }

            $type = $condition['type'];

            if (isset($seen[$type]) && $seen[$type] !== $condition['value']) {
                [$kind] = ConditionCatalog::split($type);

                return (string) __('admin-redirects.messages.condition_contradiction', [
                    'type' => __('admin-redirects.condition_types.' . $kind),
                    'first' => $seen[$type],
                    'second' => $condition['value'],
                ]);
            }

            $seen[$type] = $condition['value'];
        }

        return null;
    }
}
