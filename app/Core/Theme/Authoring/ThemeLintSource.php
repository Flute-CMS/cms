<?php

declare(strict_types = 1);

namespace Flute\Core\Theme\Authoring;

/** What a view's source holds outside the compiled PHP the lint judges: directive arguments and `@php` parts. */
final class ThemeLintSource
{
    /** CSS at-rules inside a view's <style> are not Blade directives. */
    private const CSS_AT_RULES = [
        'media',
        'supports',
        'container',
        'keyframes',
        'font',
        'import',
        'page',
        'layer',
        'property',
    ];

    /**
     * Arguments of every `@directive(…)`, read to the matching bracket across lines.
     *
     * @return list<array{name: string, code: ?string}> code null = the bracket never closes
     */
    public static function directiveArguments(string $source): array
    {
        $arguments = [];
        preg_match_all('/(?<![\w@])@([A-Za-z]+)[ \t]*\(/', $source, $found, PREG_OFFSET_CAPTURE);

        foreach ($found[0] as $n => [$whole, $offset]) {
            $name = (string) $found[1][$n][0];

            if (in_array(strtolower($name), [...self::CSS_AT_RULES, 'php'], true)) {
                continue;
            }

            $open = (int) $offset + strlen($whole) - 1;
            $close = self::closing($source, $open);
            $arguments[] = [
                'name' => $name,
                'code' => $close === null ? null : substr($source, $open + 1, $close - $open - 1),
            ];
        }

        return $arguments;
    }

    public static function unclosedDirective(string $source): ?string
    {
        foreach (self::directiveArguments($source) as $argument) {
            if ($argument['code'] === null) {
                return $argument['name'];
            }
        }

        return null;
    }

    /**
     * The raw PHP of a view as Blade takes it: `@php … @endphp` blocks first, then inline `@php(…)`.
     *
     * @return list<array{offset: int, length: int, code: string}>
     */
    public static function phpParts(string $source): array
    {
        $parts = [];
        preg_match_all('/(?<!@)@php(.*?)@endphp/s', $source, $blocks, PREG_OFFSET_CAPTURE);

        foreach ($blocks[0] as $n => [$whole, $offset]) {
            $parts[] = ['offset' => (int) $offset, 'length' => strlen($whole), 'code' => (string) $blocks[1][$n][0]];
            $source = substr_replace($source, str_repeat(' ', strlen($whole)), (int) $offset, strlen($whole));
        }

        preg_match_all('/\B@php[ \t]*\(/', $source, $inline, PREG_OFFSET_CAPTURE);

        foreach ($inline[0] as [$whole, $offset]) {
            $open = (int) $offset + strlen($whole) - 1;
            $close = self::closing($source, $open);

            if ($close !== null) {
                $parts[] = [
                    'offset' => (int) $offset,
                    'length' => $close - (int) $offset + 1,
                    'code' => substr($source, $open + 1, $close - $open - 1),
                ];
            }
        }

        return $parts;
    }

    /**
     * The statements of a raw PHP part when it is nothing but `$name = <expression>;` lines, else null.
     *
     * @return null|list<array{line: int, code: string}> line = 1-based inside the part
     */
    public static function assignments(string $code): ?array
    {
        $statements = [];
        $current = [];
        $text = '';
        $depth = 0;
        $line = 1;
        $tokens = array_slice(token_get_all('<?php ' . $code), 1);
        $tokens[] = ';';

        foreach ($tokens as $token) {
            [$id, $chunk] = is_array($token) ? [$token[0], $token[1]] : [null, $token];

            if (in_array($id, [T_CLOSE_TAG, T_INLINE_HTML, T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO, T_FUNCTION, T_FN], true)) {
                return null;
            }

            if ($id === T_COMMENT || $id === T_DOC_COMMENT || $id === T_WHITESPACE) {
                $text .= $id === T_WHITESPACE && $current !== [] ? $chunk : '';
                $line += $current === [] ? substr_count($chunk, "\n") : 0;

                continue;
            }

            $depth += in_array($chunk, ['(', '[', '{'], true) || $id === T_CURLY_OPEN ? 1 : 0;
            $depth -= in_array($chunk, [')', ']', '}'], true) ? 1 : 0;

            if ($chunk !== ';' || $id !== null || $depth !== 0) {
                $current[] = [$id, $chunk];
                $text .= $chunk;

                continue;
            }

            if ($current !== []) {
                $assigns =
                    $current[0][0] === T_VARIABLE
                    && ( ( $current[1][1] ?? '' ) === '=' || ( $current[1][0] ?? null ) === T_COALESCE_EQUAL )
                    && isset($current[2])
                    && $current[2][1] !== '&';

                if (!$assigns) {
                    return null;
                }

                $statements[] = ['line' => $line, 'code' => trim($text)];
                $line += substr_count($text, "\n");
            }

            $current = [];
            $text = '';
        }

        return $statements;
    }

    /** Offset of the bracket that closes the one at `$open`, quoted strings respected; null when it never closes. */
    public static function closing(string $text, int $open): ?int
    {
        $depth = 0;
        $quote = null;

        for ($i = $open, $length = strlen($text); $i < $length; $i++) {
            $char = $text[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }
            } elseif ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '(') {
                $depth++;
            } elseif ($char === ')' && --$depth === 0) {
                return $i;
            }
        }

        return null;
    }
}
