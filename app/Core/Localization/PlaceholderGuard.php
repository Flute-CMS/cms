<?php

declare(strict_types = 1);

namespace Flute\Core\Localization;

/**
 * A text override must stay as usable as the string it replaces: every
 * placeholder survives, and markup is limited to the tags the original had
 * unless the writer may add raw HTML anyway.
 */
final class PlaceholderGuard
{
    public const MAX_LENGTH = 5000;

    private const COLON = '/(?<![\w:]):([A-Za-z_][A-Za-z0-9_]*)/';

    private const PERCENT = '/%([A-Za-z_][A-Za-z0-9_.]*)%/';

    private const TAG = '/<\/?[A-Za-z][^<>]*>/';

    private const WILDCARD = '[\s\S]+?';

    /** @return list<string> placeholders exactly as written: `:name`, `%name%`, `{name}` */
    public static function placeholders(string $text): array
    {
        $colon = $percent = [];
        preg_match_all(self::COLON, $text, $colon);
        preg_match_all(self::PERCENT, $text, $percent);

        $found = array_merge(
            array_map(static fn(string $name): string => ':' . $name, $colon[1]),
            array_map(static fn(string $name): string => '%' . $name . '%', $percent[1]),
            array_map(static fn(string $name): string => '{' . $name . '}', self::icuArguments($text)),
        );

        return array_values(array_unique($found));
    }

    /** @return list<string> placeholders of the original that the value lost */
    public static function missing(string $original, string $value): array
    {
        return array_values(array_diff(self::placeholders($original), self::placeholders($value)));
    }

    /**
     * Without the raw-HTML right a value may only reuse the original's tags
     * verbatim (attributes included); any other `<tag` start is refused.
     */
    public static function htmlAllowed(string $original, string $value, bool $rawHtml): bool
    {
        if ($rawHtml) {
            return true;
        }

        $allowed = [];
        preg_match_all(self::TAG, $original, $allowed);
        $rest = preg_replace_callback(
            self::TAG,
            static fn(array $tag): string => in_array($tag[0], $allowed[0], true) ? '' : $tag[0],
            $value,
        );

        return !preg_match('/<[A-Za-z\/!?]/', (string) $rest);
    }

    /**
     * Anchored regex matching any rendering of $template; plural and ICU branches become alternations.
     */
    public static function pattern(string $template): string
    {
        $alternatives = array_values(array_unique(array_map(static fn(string $branch): string => self::body(
            $branch,
            false,
        ), self::pipeBranches($template))));

        return '^' . self::either($alternatives) . '$';
    }

    /**
     * ICU arguments sit at odd brace depth: `{count, plural, one {# item}}` names
     * `count` at depth 1 while `{# item}` at depth 2 is message text.
     *
     * @return list<string>
     */
    private static function icuArguments(string $text): array
    {
        $names = [];
        $depth = 0;
        $length = strlen($text);

        for ($i = 0; $i < $length; $i++) {
            if ($text[$i] === '}') {
                $depth = max(0, $depth - 1);

                continue;
            }

            if ($text[$i] !== '{') {
                continue;
            }

            $depth++;

            $match = [];

            if (( $depth % 2 ) === 1 && preg_match('/\G\{\s*([A-Za-z_][A-Za-z0-9_]*)\s*[,}]/', $text, $match, 0, $i)) {
                $names[] = $match[1];
            }
        }

        return $names;
    }

    /**
     * Branches split on top-level `|` (`||` is a literal pipe), each without its
     * Symfony interval (`{0}`, `[2,Inf[`) or `one:` prefix.
     *
     * @return list<string>
     */
    private static function pipeBranches(string $template): array
    {
        $parts = [];
        $current = '';
        $length = strlen($template);

        for ($i = 0; $i < $length; $i++) {
            $char = $template[$i];

            if ($char === '{' && ( $close = self::closing($template, $i) ) !== null) {
                $current .= substr($template, $i, $close - $i + 1);
                $i = $close;

                continue;
            }

            if ($char !== '|') {
                $current .= $char;

                continue;
            }

            if (substr($template, $i + 1, 1) === '|') {
                $current .= '|';
                $i++;

                continue;
            }

            $parts[] = $current;
            $current = '';
        }

        $parts[] = $current;

        if (count($parts) === 1) {
            return $parts;
        }

        return array_map(static fn(string $part): string => trim((string) preg_replace(
            '/^\s*(?:\{[^{}]*\}|[\[\]][^\[\]]*[\[\]]|\w+:(?=\s))\s*/',
            '',
            $part,
        )), $parts);
    }

    private static function body(string $text, bool $plural): string
    {
        $out = '';
        $literal = '';
        $length = strlen($text);
        $match = [];

        for ($i = 0; $i < $length; $i++) {
            $close = $text[$i] === '{' ? self::closing($text, $i) : null;
            $token = null;

            if ($close !== null) {
                $token = self::argument(substr($text, $i + 1, $close - $i - 1), $plural);
                $i = $close;
            } elseif ($plural && $text[$i] === '#') {
                $token = self::WILDCARD;
            } elseif (preg_match(
                '/\G(?:(?<![\w:]):[A-Za-z_][A-Za-z0-9_]*|%[A-Za-z_][A-Za-z0-9_.]*%)/',
                $text,
                $match,
                0,
                $i,
            )) {
                $token = self::WILDCARD;
                $i += strlen($match[0]) - 1;
            }

            if ($token === null) {
                $literal .= $text[$i];

                continue;
            }

            $out .= preg_quote($literal, '/') . $token;
            $literal = '';
        }

        return $out . preg_quote($literal, '/');
    }

    private static function argument(string $inner, bool $plural): string
    {
        $match = [];

        if (!preg_match('/^\s*[A-Za-z_]\w*\s*,\s*(plural|selectordinal|select)\s*,(.*)$/s', $inner, $match)) {
            return self::WILDCARD;
        }

        $plural = $plural || $match[1] !== 'select';
        $rest = $match[2];
        $alternatives = [];
        $selector = [];
        $offset = 0;

        while (preg_match('/\G\s*(?:offset:\s*\d+\s*)?[=\w-]+\s*\{/', $rest, $selector, 0, $offset)) {
            $open = $offset + strlen($selector[0]) - 1;
            $close = self::closing($rest, $open);

            if ($close === null) {
                break;
            }

            $alternatives[] = self::body(substr($rest, $open + 1, $close - $open - 1), $plural);
            $offset = $close + 1;
        }

        return $alternatives === [] ? self::WILDCARD : '(?:' . implode('|', array_unique($alternatives)) . ')';
    }

    /** @param list<string> $alternatives */
    private static function either(array $alternatives): string
    {
        return count($alternatives) === 1 ? $alternatives[0] : '(?:' . implode('|', $alternatives) . ')';
    }

    private static function closing(string $text, int $open): ?int
    {
        $depth = 0;
        $length = strlen($text);

        for ($i = $open; $i < $length; $i++) {
            if ($text[$i] === '{') {
                $depth++;
            } elseif ($text[$i] === '}' && --$depth === 0) {
                return $i;
            }
        }

        return null;
    }
}
