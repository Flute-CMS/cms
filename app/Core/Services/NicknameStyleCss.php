<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Core\Support\CssGuard;

/**
 * Sanitizer + scoper for admin-authored nickname-style CSS.
 *
 * Input is either bare declarations (`color: red; text-shadow: …`) or rules whose
 * selectors start with `&` (the name element) or are descendants of it. Output is
 * every rule rewritten under `.nick-style--{slug}`; anything that cannot be scoped
 * is dropped, never passed through: other at-rules, nested blocks, sibling
 * combinators, off-site `url()`, script-ish values, CSS escapes. `@keyframes` are
 * renamed to `nick-{slug}-{name}` so styles cannot clobber each other.
 */
final class NicknameStyleCss
{
    public const MAX_LENGTH = 8000;

    private const FRAME = '(?:from|to|\d{1,3}(?:\.\d+)?%)';

    public static function scope(string $css, string $slug): string
    {
        if (preg_match('/^[a-z0-9][a-z0-9-]{0,63}$/', $slug) !== 1) {
            return '';
        }

        $scope = '.nick-style--' . $slug;
        $css = self::clean($css);

        if (trim($css) === '') {
            return '';
        }

        if (!str_contains($css, '{')) {
            $declarations = self::declarations($css);

            return $declarations === '' ? '' : $scope . '{' . $declarations . '}';
        }

        $keyframes = [];
        $out = self::rules($css, $scope, $slug, $keyframes);

        if ($keyframes === []) {
            return $out;
        }

        $names = implode('|', array_map(static fn(string $n): string => preg_quote($n, '/'), array_keys($keyframes)));

        return (string) preg_replace_callback(
            '/(animation(?:-name)?\s*:)([^;}]*)/i',
            static fn(array $m): string => $m[1]
            . preg_replace_callback(
                '/(?<![\w-])(' . $names . ')(?![\w-])/',
                static fn(array $n): string => $keyframes[$n[1]],
                $m[2],
            ),
            $out,
        );
    }

    private static function clean(string $css): string
    {
        $css = mb_substr($css, 0, self::MAX_LENGTH);
        $css = (string) preg_replace('~/\*.*?(\*/|$)~s', '', $css);

        // Markup (`</style>`) has no legitimate use here; escapes are rejected per declaration.
        return str_replace(['<', "\0"], '', $css);
    }

    /** @param array<string, string> $keyframes */
    private static function rules(string $css, string $scope, string $slug, array &$keyframes): string
    {
        $out = '';
        $i = 0;
        $len = strlen($css);

        while ($i < $len) {
            [$prelude, $stop, $i] = self::readUntil($css, $i);
            if ($stop !== '{') {
                continue;
            }

            [$body, $i] = self::readBlock($css, $i);
            $prelude = trim($prelude);

            if ($prelude === '') {
                continue;
            }

            if ($prelude[0] === '@') {
                $out .= self::atRule($prelude, $body, $scope, $slug, $keyframes);

                continue;
            }

            $selector = self::selectors($prelude, $scope);
            if ($selector === '' || str_contains($body, '{')) {
                continue;
            }

            $declarations = self::declarations($body);
            if ($declarations !== '') {
                $out .= $selector . '{' . $declarations . '}';
            }
        }

        return $out;
    }

    /** @param array<string, string> $keyframes */
    private static function atRule(
        string $prelude,
        string $body,
        string $scope,
        string $slug,
        array &$keyframes,
    ): string {
        if (preg_match('/^@(media|supports)\s+([^{};@]+)$/i', $prelude, $m) === 1) {
            if (self::hasBlocked($m[2]) || stripos($m[2], 'url(') !== false) {
                return '';
            }

            $inner = self::rules($body, $scope, $slug, $keyframes);

            return $inner === '' ? '' : '@' . strtolower($m[1]) . ' ' . trim($m[2]) . '{' . $inner . '}';
        }

        if (preg_match('/^@(-webkit-)?keyframes\s+([a-zA-Z_][\w-]{0,40})$/', $prelude, $m) !== 1) {
            return '';
        }

        $name = 'nick-' . $slug . '-' . $m[2];
        $keyframes[$m[2]] = $name;

        $frames = '';
        $i = 0;
        $len = strlen($body);
        while ($i < $len) {
            [$selector, $stop, $i] = self::readUntil($body, $i);
            if ($stop !== '{') {
                continue;
            }

            [$inner, $i] = self::readBlock($body, $i);
            $selector = strtolower(trim($selector));
            $pattern = '/^' . self::FRAME . '(\s*,\s*' . self::FRAME . ')*$/';

            if (preg_match($pattern, $selector) !== 1 || str_contains($inner, '{')) {
                continue;
            }

            $frames .= $selector . '{' . self::declarations($inner) . '}';
        }

        return $frames === '' ? '' : '@keyframes ' . $name . '{' . $frames . '}';
    }

    private static function selectors(string $prelude, string $scope): string
    {
        $out = [];

        foreach (self::splitTop($prelude, ',') as $part) {
            $part = trim((string) preg_replace('/\s+/', ' ', $part));

            if (
                $part === ''
                || self::hasBlocked($part)
                || str_contains($part, '@')
                || self::hasTopLevel($part, ['~', '+'])
            ) {
                continue;
            }

            if (str_starts_with($part, '&')) {
                // `&-x` would name another style's class; only pseudo/attr/compound/descendant may follow.
                if (preg_match('/^&($|[\s:.\[#>])/', $part) !== 1 || substr_count($part, '&') !== 1) {
                    continue;
                }

                $out[] = $scope . substr($part, 1);

                continue;
            }

            if (str_contains($part, '&')) {
                continue;
            }

            $out[] = $scope . ' ' . $part;
        }

        return implode(',', $out);
    }

    private static function declarations(string $body): string
    {
        $out = '';

        foreach (self::splitTop($body, ';') as $declaration) {
            $colon = strpos($declaration, ':');
            if ($colon === false) {
                continue;
            }

            $property = strtolower(trim(substr($declaration, 0, $colon)));
            $value = trim(substr($declaration, $colon + 1));

            if (
                $value === ''
                || preg_match('/^(--[a-z0-9-]+|-?[a-z][a-z-]*)$/', $property) !== 1
                || self::hasBlocked($property . ':' . $value)
                || $property === 'position' && preg_match('/\bfixed\b/i', $value) === 1
            ) {
                continue;
            }

            $out .= $property . ':' . $value . ';';
        }

        return $out;
    }

    private static function hasBlocked(string $value): bool
    {
        return str_contains($value, '\\') || CssGuard::blocked($value, true);
    }

    /** @param list<string> $chars */
    private static function hasTopLevel(string $value, array $chars): bool
    {
        $depth = 0;
        $quote = null;
        $len = strlen($value);

        for ($i = 0; $i < $len; $i++) {
            $c = $value[$i];
            if ($quote !== null) {
                $quote = $c === $quote ? null : $quote;
            } elseif ($c === '"' || $c === "'") {
                $quote = $c;
            } elseif ($c === '(' || $c === '[') {
                $depth++;
            } elseif ($c === ')' || $c === ']') {
                $depth = max(0, $depth - 1);
            } elseif ($depth === 0 && in_array($c, $chars, true)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function splitTop(string $value, string $delimiter): array
    {
        $parts = [];
        $current = '';
        $depth = 0;
        $quote = null;
        $len = strlen($value);

        for ($i = 0; $i < $len; $i++) {
            $c = $value[$i];
            if ($quote !== null) {
                $quote = $c === $quote ? null : $quote;
            } elseif ($c === '"' || $c === "'") {
                $quote = $c;
            } elseif ($c === '(' || $c === '[') {
                $depth++;
            } elseif ($c === ')' || $c === ']') {
                $depth = max(0, $depth - 1);
            } elseif ($c === $delimiter && $depth === 0) {
                $parts[] = $current;
                $current = '';

                continue;
            }

            $current .= $c;
        }

        $parts[] = $current;

        return $parts;
    }

    /** @return array{0: string, 1: string, 2: int} text, stop char ('' at end), index after the stop char */
    private static function readUntil(string $css, int $i): array
    {
        $text = '';
        $quote = null;
        $len = strlen($css);

        for (; $i < $len; $i++) {
            $c = $css[$i];
            if ($quote !== null) {
                $quote = $c === $quote ? null : $quote;
            } elseif ($c === '"' || $c === "'") {
                $quote = $c;
            } elseif ($c === '{' || $c === ';' || $c === '}') {
                return [$text, $c, $i + 1];
            }

            $text .= $c;
        }

        return [$text, '', $len];
    }

    /** @return array{0: string, 1: int} block content, index after its closing brace */
    private static function readBlock(string $css, int $i): array
    {
        $depth = 1;
        $quote = null;
        $start = $i;
        $len = strlen($css);

        for (; $i < $len; $i++) {
            $c = $css[$i];
            if ($quote !== null) {
                $quote = $c === $quote ? null : $quote;
            } elseif ($c === '"' || $c === "'") {
                $quote = $c;
            } elseif ($c === '{') {
                $depth++;
            } elseif ($c === '}' && --$depth === 0) {
                return [substr($css, $start, $i - $start), $i + 1];
            }
        }

        return [substr($css, $start), $len];
    }
}
