<?php

declare(strict_types = 1);

namespace Flute\Core\Theme\Authoring;

/** The brackets and arguments of a call in a view's PHP tokens. */
final class ThemeLintTokens
{
    /** @param list<array{0: ?int, 1: string}> $tokens */
    public static function opening(array $tokens, int $close): ?int
    {
        $depth = 0;

        for ($j = $close; $j >= 0; $j--) {
            if (in_array($tokens[$j][1], [')', ']', '}'], true) && $tokens[$j][0] === null) {
                $depth++;
            } elseif (
                (
                    $tokens[$j][0] === null
                    && in_array($tokens[$j][1], ['(', '[', '{'], true)
                    || $tokens[$j][0] === T_CURLY_OPEN
                )
                && --$depth === 0
            ) {
                return $j;
            }
        }

        return null;
    }

    /**
     * The tokens of each argument of the call whose `(` is at `$open`.
     *
     * @param list<array{0: ?int, 1: string}> $tokens
     * @return non-empty-list<list<array{0: ?int, 1: string}>>
     */
    public static function arguments(array $tokens, int $open): array
    {
        $close = self::callEnd($tokens, $open) ?? count($tokens);
        $arguments = [[]];
        $depth = 0;

        for ($j = $open + 1; $j < $close; $j++) {
            [$id, $text] = $tokens[$j];

            if (in_array($text, ['(', '[', '{'], true) || $id === T_CURLY_OPEN) {
                $depth++;
            } elseif (in_array($text, [')', ']', '}'], true)) {
                $depth--;
            } elseif ($text === ',' && $depth === 0) {
                $arguments[] = [];

                continue;
            }

            $arguments[array_key_last($arguments)][] = $tokens[$j];
        }

        return $arguments;
    }

    /** @param list<array{0: ?int, 1: string}> $tokens */
    public static function callEnd(array $tokens, int $open): ?int
    {
        $depth = 0;

        for ($j = $open, $count = count($tokens); $j < $count; $j++) {
            if (in_array($tokens[$j][1], ['(', '[', '{'], true) || $tokens[$j][0] === T_CURLY_OPEN) {
                $depth++;
            } elseif (in_array($tokens[$j][1], [')', ']', '}'], true) && --$depth === 0) {
                return $j;
            }
        }

        return null;
    }

    /**
     * Index of the first token of the n-th argument of the call whose `(` is at `$open`; null when there is none.
     *
     * @param list<array{0: ?int, 1: string}> $tokens
     */
    public static function argumentStart(array $tokens, int $open, int $position): ?int
    {
        $depth = 0;
        $index = 0;

        for ($j = $open, $count = count($tokens); $j < $count; $j++) {
            $text = $tokens[$j][1];

            if (in_array($text, ['(', '[', '{'], true) || $tokens[$j][0] === T_CURLY_OPEN) {
                if (++$depth === 1 && $position === 0) {
                    return ( $tokens[$j + 1][1] ?? ')' ) === ')' ? null : $j + 1;
                }

                continue;
            }

            if (in_array($text, [')', ']', '}'], true) && --$depth === 0) {
                return null;
            }

            if ($text === ',' && $depth === 1 && ++$index === $position) {
                return isset($tokens[$j + 1]) ? $j + 1 : null;
            }
        }

        return null;
    }

    /**
     * What the chain before the `->` at `$arrow` starts from: a helper name (`user` for `user()->…`), a variable
     * (`$attributes`) or `*` for anything else; whether the call stands directly on it; the root variable's index.
     *
     * @param list<array{0: ?int, 1: string}> $tokens
     * @return array{0: string, 1: bool, 2: ?int}
     */
    public static function receiver(array $tokens, int $arrow): array
    {
        $arrows = [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR];
        $direct = true;
        $j = $arrow - 1;

        while ($j >= 0) {
            [$id, $text] = $tokens[$j];

            if ($id === null && in_array($text, [')', ']', '}'], true)) {
                $open = self::opening($tokens, $j);
                if ($open === null) {
                    return ['*', false, null];
                }

                if ($text !== ')') {
                    // An index: the chain goes on from what is indexed.
                    $direct = false;
                    $j = $open - 1;

                    continue;
                }

                $callee = $tokens[$open - 1] ?? [null, ''];
                $before = $tokens[$open - 2] ?? [null, ''];

                if (
                    !in_array($callee[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE], true)
                    || $before[0] === T_DOUBLE_COLON
                ) {
                    return ['*', false, null];
                }

                if (in_array($before[0], $arrows, true)) {
                    $direct = false;
                    $j = $open - 3;

                    continue;
                }

                return [strtolower(ltrim($callee[1], '\\')), $direct, $open - 1];
            }

            if ($id === T_STRING && in_array($tokens[$j - 1][0] ?? null, $arrows, true)) {
                $direct = false;
                $j -= 2;

                continue;
            }

            return (
                $id === T_VARIABLE && ( $tokens[$j - 1][0] ?? null ) !== T_DOUBLE_COLON
                    ? [strtolower($text), $direct, $j]
                    : ['*', false, null]
            );
        }

        return ['*', false, null];
    }
}
