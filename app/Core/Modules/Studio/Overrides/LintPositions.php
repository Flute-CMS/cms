<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Overrides;

/**
 * Source positions for code-editor diagnostics over authored markup: what ComponentMarkup::clean
 * reports about a parsed element mapped back to its place in the text the admin typed.
 *
 * @phpstan-type Diagnostic array{line: int, col: int, len: int, severity: string, code: string, message: string}
 */
final class LintPositions
{
    /**
     * A ComponentMarkup::clean reporter appending one warning per dropped or rewritten piece to $out.
     *
     * @param list<Diagnostic> $out
     * @param string $prefix lang key prefix of the messages, e.g. `studio.blocks.lint.`
     */
    public static function reporter(string $source, array &$out, string $prefix): \Closure
    {
        $starts = null;

        return static function (\DOMElement $el, string $why, ?string $attr) use (
            $source,
            &$out,
            &$starts,
            $prefix,
        ): void {
            $starts ??= self::starts($el, $source);
            $offset = $starts[spl_object_id($el)] ?? 0;
            $len = strlen($el->tagName) + 1;

            if (
                $attr !== null
                && preg_match(
                    '/[\s"\'\/]' . preg_quote($attr, '/') . '(?=[\s=>\/])/i',
                    $source,
                    $m,
                    PREG_OFFSET_CAPTURE,
                    $offset,
                ) === 1
            ) {
                $offset = $m[0][1] + 1;
                $len = strlen($attr);
            }

            $out[] = self::at($source, $offset, $len, 'warning', $prefix . $why, [
                'tag' => strtolower($el->tagName),
                'attr' => (string) $attr,
            ]);
        };
    }

    /**
     * Byte offset → 1-based line and column in characters (the editor counts UTF-16 units; the
     * templates' Cyrillic and Latin are one unit each). `$key` is the full lang key; its last
     * segment is the diagnostic code.
     *
     * @param array<string, string|int> $params
     * @return Diagnostic
     */
    public static function at(
        string $source,
        int $offset,
        int $len,
        string $severity,
        string $key,
        array $params = [],
    ): array {
        $before = substr($source, 0, $offset);
        $lineStart = strrpos($before, "\n");
        $lineStart = $lineStart === false ? 0 : $lineStart + 1;
        $dot = strrpos($key, '.');

        return [
            'line' => substr_count($before, "\n") + 1,
            'col' => mb_strlen(substr($source, $lineStart, $offset - $lineStart)) + 1,
            'len' => mb_strlen(substr($source, $offset, $len)),
            'severity' => $severity,
            'code' => $dot === false ? $key : substr($key, $dot + 1),
            'message' => __($key, $params),
        ];
    }

    /**
     * @return array<int, int>
     */
    private static function starts(\DOMElement $el, string $source): array
    {
        $root = $el->ownerDocument?->getElementById('__component_root__');
        preg_match_all(
            '/<!--.*?-->|<([a-zA-Z][a-zA-Z0-9-]*)/s',
            $source,
            $tokens,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
        );
        $tokens = array_values(array_filter($tokens, static fn(array $t): bool => isset($t[1])));
        $map = [];
        $at = 0;

        foreach ($root?->getElementsByTagName('*') ?? [] as $node) {
            for ($i = $at; $i < count($tokens); $i++) {
                if (strtolower($tokens[$i][1][0]) === strtolower($node->tagName)) {
                    $map[spl_object_id($node)] = $tokens[$i][0][1];
                    $at = $i + 1;

                    break;
                }
            }
        }

        return $map;
    }
}
