<?php

declare(strict_types = 1);

namespace Flute\Core\Localization;

/**
 * A community translation must stay as usable as the English string it replaces: the same
 * placeholders (`:name`, `{name}`, `%s`/`%1$s`, `%name%`), the same HTML tags byte for byte,
 * and plural branches only where English has them: how many is up to the language. Bare `<` / `>` are counted too: an unclosed
 * `<img src=x onerror=…` is no tag to the regex, but the browser closes it at the next `>`.
 */
final class CommunityPhraseGuard
{
    /** The most any language has (Arabic). */
    private const MAX_FORMS = 6;

    /** @return list<string> every placeholder exactly as written */
    public static function placeholders(string $text): array
    {
        $found = PlaceholderGuard::placeholders($text);

        foreach (self::printf($text) as $token) {
            $found[] = $token;
        }

        $found = array_values(array_unique($found));
        sort($found);

        return $found;
    }

    /** @return list<string> exact tag strings (`<a href="/x">`, `</a>`), sorted */
    public static function tags(string $text): array
    {
        preg_match_all('/<\/?[A-Za-z][^<>]*>/', $text, $m);
        $tags = $m[0];
        sort($tags);

        return $tags;
    }

    /** Number of `|` plural branches; `||` is a literal pipe and `{...}` plural forms do not split. */
    public static function pluralParts(string $text): int
    {
        $pipes = 0;
        $depth = 0;
        $length = strlen($text);

        for ($i = 0; $i < $length; $i++) {
            $char = $text[$i];

            if ($char === '{') {
                $depth++;

                continue;
            }

            if ($char === '}') {
                $depth = max(0, $depth - 1);

                continue;
            }

            if ($char === '|' && $depth === 0) {
                if (substr($text, $i + 1, 1) === '|') {
                    $i++;

                    continue;
                }

                $pipes++;
            }
        }

        return $pipes + 1;
    }

    public static function valid(string $english, string $text): bool
    {
        $plural = self::pluralParts($english) > 1;
        // Each branch of a plural repeats the tags.
        $tags = static fn(string $value): array => $plural
            ? array_values(array_unique(self::tags($value)))
            : self::tags($value);
        $bare = static fn(string $value, string $sign): int => substr_count($value, $sign) - count(self::tags($value));

        return (
            self::placeholders($english) === self::placeholders($text)
            && $tags($english) === $tags($text)
            && !self::opensTag($text)
            && $bare($english, '<') === $bare($text, '<')
            && $bare($english, '>') === $bare($text, '>')
            && ( $plural ? self::pluralParts($text) <= self::MAX_FORMS : self::pluralParts($text) === 1 )
        );
    }

    /** A `<` left outside the complete tags that a browser would still start a tag or a comment with. */
    private static function opensTag(string $text): bool
    {
        return preg_match('/<[A-Za-z\/!?]/', (string) preg_replace('/<\/?[A-Za-z][^<>]*>/', ' ', $text)) === 1;
    }

    /** @return list<string> printf-style `%s` / `%1$s` tokens; `%name%` and `%%` are not printf */
    private static function printf(string $text): array
    {
        $text = (string) preg_replace('/%[A-Za-z_][A-Za-z0-9_.]*%/', '', $text);
        preg_match_all('/(?<!%)%(?:\d+\$)?[a-zA-Z]/', $text, $m);

        return array_values(array_unique($m[0]));
    }
}
