<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Support;

use Flute\Core\Support\CssGuard;

/**
 * Author-supplied CSS. CSS is code that runs on every visitor, so
 * this is a trust boundary, not a formatting pass:
 *
 * - `@import` and `url(https://…)` would fetch third-party code and leak the
 *   referrer of every visitor — rejected, not rewritten;
 * - `expression()` / `behavior:` / `-moz-binding` are script execution;
 * - unbalanced braces let a block leak into the rest of the page — the whole
 *   sheet is rejected rather than guessed at.
 *
 * Block CSS is scoped on RENDER (not on write) so that duplicating a node does
 * not carry the original node's selector.
 */
final class CustomCssSanitizer
{
    public const MAX_SITE = 65_536;

    public const MAX_PAGE = 16_384;

    public const MAX_BLOCK = 4_096;

    public const REASON_TOO_LARGE = 'too_large';

    public const REASON_UNBALANCED = 'unbalanced';

    public const REASON_FORBIDDEN = 'forbidden';

    /** Part of every memo key of rendered(): bump it when sanitize() or scope() changes what they emit. */
    public const VERSION = 1;

    /** At-rules whose body holds selectors and therefore has to be scoped too. */
    private const NESTED_AT = ['@media', '@supports', '@container', '@layer', '@scope'];

    /**
     * @return string clean CSS, unscoped
     * @throws \InvalidArgumentException with one of the REASON_* codes as message
     */
    public static function sanitize(string $css, int $maxBytes): string
    {
        $css = trim(self::stripComments($css));

        if ($css === '') {
            return '';
        }

        if (strlen($css) > $maxBytes) {
            throw new \InvalidArgumentException(self::REASON_TOO_LARGE);
        }

        if (CssGuard::blocked($css)) {
            throw new \InvalidArgumentException(self::REASON_FORBIDDEN);
        }

        if (!self::balanced($css)) {
            throw new \InvalidArgumentException(self::REASON_UNBALANCED);
        }

        // Every sink prints this inside <style>: a `</style>` in a string would end it. `<` means
        // nothing in CSS outside strings/urls, and there the escape decodes back to the same `<`.
        return str_replace('<', '\\3c ', $css);
    }

    /** Same checks, but invalid CSS yields '' instead of an exception. */
    public static function tolerant(string $css, int $maxBytes): string
    {
        try {
            return self::sanitize($css, $maxBytes);
        } catch (\InvalidArgumentException) {
            return '';
        }
    }

    /**
     * tolerant() then scope() for a render path. A sheet costs milliseconds; `$memo` keeps the result in the cache by
     * content — pass false for a draft that changes on every edit. A cache failure computes it directly.
     */
    public static function rendered(string $css, int $maxBytes, ?string $scope = null, bool $memo = false): string
    {
        $build = static function () use ($css, $maxBytes, $scope): string {
            $clean = self::tolerant($css, $maxBytes);

            return $scope === null || $clean === '' ? $clean : self::scope($clean, $scope);
        };

        if (!$memo || trim($css) === '') {
            return $build();
        }

        try {
            $hit = cache()->callback(
                'sections.css.' . self::VERSION . '.' . md5($maxBytes . '|' . $scope . '|' . $css),
                $build,
                3600,
            );
        } catch (\Throwable) {
            return $build();
        }

        return is_string($hit) ? $hit : $build();
    }

    /**
     * Prefix every selector with $scope. `&` refers to the scope root, so
     * `& { … }` styles the node itself and `.title { … }` its descendants.
     */
    public static function scope(string $css, string $scope): string
    {
        $css = self::stripComments($css);
        $out = '';
        $buffer = '';
        // what the CURRENT block expects from its children; `@media` keeps
        // expecting rules, so selectors inside it get scoped too
        $context = [true];

        for ($i = 0, $length = strlen($css); $i < $length; $i++) {
            $skip = self::opaque($css, $i);

            if ($skip > 1) {
                $buffer .= substr($css, $i, $skip);
                $i += $skip - 1;

                continue;
            }

            $char = $css[$i];

            if ($char === '{') {
                $prelude = trim($buffer);
                $buffer = '';
                $rules = $context[count($context) - 1];

                if (!$rules) {
                    $context[] = false;
                    $out .= $prelude . '{';

                    continue;
                }

                if (str_starts_with($prelude, '@')) {
                    $name = strtolower((string) strtok($prelude, " \t\n({"));
                    $context[] = in_array($name, self::NESTED_AT, true);
                    $out .= $prelude . '{';

                    continue;
                }

                $context[] = false;
                $out .= self::scopeSelectors($prelude, $scope) . '{';

                continue;
            }

            if ($char === '}') {
                if (count($context) > 1) {
                    array_pop($context);
                }
                $out .= $buffer . '}';
                $buffer = '';

                continue;
            }

            $buffer .= $char;
        }

        return $out . $buffer;
    }

    private static function scopeSelectors(string $selectors, string $scope): string
    {
        $out = [];

        foreach (self::split($selectors) as $selector) {
            $selector = trim($selector);

            if ($selector === '') {
                continue;
            }

            $out[] = str_contains($selector, '&') ? str_replace('&', $scope, $selector) : $scope . ' ' . $selector;
        }

        return implode(',', $out);
    }

    /** @return list<string> comma-split at top level: `:is(a, b)` stays one selector */
    private static function split(string $selectors): array
    {
        $out = [];
        $buffer = '';
        $depth = 0;

        for ($i = 0, $len = strlen($selectors); $i < $len; $i++) {
            $char = $selectors[$i];

            if ($char === '(' || $char === '[') {
                $depth++;
            } elseif ($char === ')' || $char === ']') {
                $depth--;
            } elseif ($char === ',' && $depth <= 0) {
                $out[] = $buffer;
                $buffer = '';

                continue;
            }

            $buffer .= $char;
        }

        $out[] = $buffer;

        return $out;
    }

    private static function stripComments(string $css): string
    {
        return (string) preg_replace('#/\*.*?\*/#s', '', $css);
    }

    private static function balanced(string $css): bool
    {
        $depth = 0;

        for ($i = 0, $len = strlen($css); $i < $len; $i++) {
            $i += self::opaque($css, $i) - 1;

            if ($css[$i] === '{') {
                $depth++;
            } elseif ($css[$i] === '}') {
                $depth--;

                if ($depth < 0) {
                    return false;
                }
            }
        }

        return $depth === 0;
    }

    private static function opaque(string $css, int $i): int
    {
        $char = $css[$i];

        if ($char === '\\') {
            return min(2, strlen($css) - $i);
        }

        if ($char !== '"' && $char !== "'") {
            return 1;
        }

        $len = strlen($css);

        for ($j = $i + 1; $j < $len; $j++) {
            if ($css[$j] === '\\') {
                $j++;
            } elseif ($css[$j] === $char || $css[$j] === "\n") {
                return $j - $i + 1;
            }
        }

        return $len - $i;
    }
}
