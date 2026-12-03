<?php

declare(strict_types = 1);

namespace Flute\Core\Template;

/**
 * Adds vendor-prefixed twins of the few declarations a browser in use still reads only by a prefixed name.
 * The tables are the whole policy, and they follow the reference Autoprefixer's data
 * (caniuse) for this floor: Chrome and Edge 109, Firefox 115, Safari 15.4, Samsung
 * Internet 23 — the browsers of about 94% of visitors. An entry goes in while one of
 * them needs the prefix and comes out when none does.
 * To review it, ask the reference what it would add for the same floor:
 * `npx autoprefixer --info` with those versions as the browserslist query.
 *
 * Left out on purpose: what only Chrome 109 or Safari 15 want and a page lives without
 * (`:autofill`, `:fullscreen`, `image-set()`, `min-resolution`), and every prefix of an
 * engine long gone (`-ms-flexbox`, `-webkit-transition`, `-o-object-fit`).
 */
final class Autoprefixer
{
    /** Property → the names to copy it under. */
    private const PROPERTIES = [
        // Safari before 18.
        'backdrop-filter' => ['-webkit-backdrop-filter'],
        // Safari, every version so far.
        'user-select' => ['-webkit-user-select'],
        'box-decoration-break' => ['-webkit-box-decoration-break'],
        'initial-letter' => ['-webkit-initial-letter'],
        'text-decoration-skip-ink' => ['-webkit-text-decoration-skip-ink'],
        'text-decoration-skip' => ['-webkit-text-decoration-skip'],
        // Safari on iOS; Firefox on Android.
        'text-size-adjust' => ['-webkit-text-size-adjust', '-moz-text-size-adjust'],
        // Safari before 17.
        'hyphens' => ['-webkit-hyphens'],
        // Chrome before 136.
        'print-color-adjust' => ['-webkit-print-color-adjust'],
        // Chrome before 120.
        'mask' => ['-webkit-mask'],
        'mask-image' => ['-webkit-mask-image'],
        'mask-size' => ['-webkit-mask-size'],
        'mask-position' => ['-webkit-mask-position'],
        'mask-position-x' => ['-webkit-mask-position-x'],
        'mask-position-y' => ['-webkit-mask-position-y'],
        'mask-repeat' => ['-webkit-mask-repeat'],
        'mask-origin' => ['-webkit-mask-origin'],
        'mask-clip' => ['-webkit-mask-clip'],
        // The prefixed one takes the compositing operators by their older names.
        'mask-composite' => ['-webkit-mask-composite'],
        // Known to WebKit and Blink under the name it had before the specification renamed it.
        'mask-border' => ['-webkit-mask-box-image'],
        'mask-border-source' => ['-webkit-mask-box-image-source'],
        'mask-border-slice' => ['-webkit-mask-box-image-slice'],
        'mask-border-width' => ['-webkit-mask-box-image-width'],
        'mask-border-outset' => ['-webkit-mask-box-image-outset'],
        'mask-border-repeat' => ['-webkit-mask-box-image-repeat'],
        // Only for `text`, the one value Chrome before 120 wants prefixed.
        'background-clip' => ['-webkit-background-clip'],
        // Only as a shorthand of several parts: Safari reads a lone line unprefixed and nothing more.
        'text-decoration' => ['-webkit-text-decoration'],
    ];

    /** `mask-composite` keyword → what `-webkit-mask-composite` calls it. */
    private const COMPOSITE = [
        'add' => 'source-over',
        'subtract' => 'source-out',
        'intersect' => 'source-in',
        'exclude' => 'xor',
    ];

    /** Where `stretch` is a size, and so has the older spellings `-webkit-fill-available` and `-moz-available`. */
    private const SIZES = 'min-inline-size|max-inline-size|min-block-size|max-block-size|inline-size|block-size|min-width|max-width|min-height|max-height|width|height';

    private const STRING = '(?:"(?:[^"\\\\]|\\\\.)*+"|\'(?:[^\'\\\\]|\\\\.)*+\')';

    private static ?string $pattern = null;

    public static function prefix(string $css): string
    {
        $flags = PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL;

        // Nothing found, or the pattern gave up on a stylesheet beyond the engine's limits: unprefixed is better than none.
        if (!preg_match_all(self::pattern(), $css, $found, $flags)) {
            return $css;
        }

        $out = '';
        $from = 0;

        foreach ($found as $m) {
            $at = (int) $m[0][1];
            $name = (string) ( $m['name'][0] ?? '' );
            $value = (string) ( $m['value'][0] ?? '' );

            if (strtolower($name) === 'transition') {
                // The one declaration that is rewritten, not preceded: its own list grows.
                $moved = self::moves($value);

                if ($moved !== $value) {
                    $out .= substr($css, $from, $at - $from) . $name . $m['colon'][0] . $moved;
                    $from = $at + strlen((string) $m[0][0]);
                }

                continue;
            }

            $twins = is_string($m['size'][0] ?? null)
                ? self::sizes($css, $at, $m['size'][0], (string) $m['gap'][0], (string) $m['stretch'][0])
                : self::twins($css, $at, $name, (string) $m['colon'][0], $value);

            if ($twins !== '') {
                $out .= substr($css, $from, $at - $from) . $twins;
                $from = $at;
            }
        }

        return $out . substr($css, $from);
    }

    /** The prefixed copies of one declaration, as text to put before it. */
    private static function twins(string $css, int $at, string $name, string $colon, string $value): string
    {
        $property = strtolower($name);
        $bare = trim((string) preg_replace('/!\s*important\s*$/i', '', $value));

        if ($property === 'background-clip' && preg_match('/\btext\b/i', $bare) !== 1) {
            return '';
        }

        if ($property === 'text-decoration' && preg_match('/\s/', $bare) !== 1) {
            return '';
        }

        if ($property === 'mask-composite') {
            $value = (string) preg_replace_callback(
                '/\b(?:add|subtract|intersect|exclude)\b/i',
                static fn(array $word): string => self::COMPOSITE[strtolower($word[0])],
                $value,
            );
        }

        $block = self::block($css, $at);
        $twins = '';

        foreach (self::PROPERTIES[$property] as $twin) {
            // Written by hand already: the author's twin stands.
            if (preg_match('/(?<![\w-])' . $twin . '\s*:/i', $block) !== 1) {
                $twins .= $twin . $colon . $value . ';';
            }
        }

        return $twins;
    }

    /**
     * A transition of a listed property, with the same transition added for its prefixed name:
     * an engine that knows the property by that name only would otherwise switch it at once.
     * Added to the list itself — a twin declaration before it would be overridden by this one.
     */
    private static function moves(string $value): string
    {
        preg_match('/^(.*?)(\s*!\s*important\s*)?$/is', $value, $parts);
        $list = $parts[1] ?? $value;
        $added = '';
        $depth = 0;
        $start = 0;

        for ($i = 0, $end = strlen($list); $i <= $end; $i++) {
            $char = $list[$i] ?? ',';
            $depth += $char === '(' ? 1 : ( $char === ')' ? -1 : 0 );

            if ($char !== ',' || $depth > 0) {
                continue;
            }

            $item = substr($list, $start, $i - $start);
            $start = $i + 1;

            if (preg_match('/^\s*([a-z-]+)/i', $item, $word) !== 1) {
                continue;
            }

            $twin = self::PROPERTIES[strtolower($word[1])][0] ?? null;

            if ($twin !== null && stripos($list, $twin) === false) {
                $added .= ',' . preg_replace('/^(\s*)[a-z-]+/i', '$1' . $twin, $item);
            }
        }

        return $added === '' ? $value : $list . $added . ( $parts[2] ?? '' );
    }

    /** `width: stretch` under the two names it had before. */
    private static function sizes(string $css, int $at, string $name, string $colon, string $value): string
    {
        $older = '/(?<![\w-])' . preg_quote($name, '/') . '\s*:\s*-webkit-fill-available/i';

        if (preg_match($older, self::block($css, $at)) === 1) {
            return '';
        }

        return (
            $name
            . $colon
            . preg_replace('/^stretch/i', '-webkit-fill-available', $value)
            . ';'
            . $name
            . $colon
            . preg_replace('/^stretch/i', '-moz-available', $value)
            . ';'
        );
    }

    private static function block(string $css, int $at): string
    {
        $before = substr($css, 0, $at);
        $from = max((int) strrpos($before, '{'), (int) strrpos($before, '}'));
        $to = strpos($css, '}', $at);

        return substr($css, $from, ( $to === false ? strlen($css) : $to ) - $from);
    }

    /**
     * A declaration of a listed property — its name, the colon, and a value that runs to the `;`
     * or `}` ending it — or a size set to `stretch`. Strings, comments and brackets inside a value
     * are stepped over whole, so a `;` in a data URI is not taken for its end. Comments and strings
     * outside a declaration are skipped, so a property named in one is text.
     */
    private static function pattern(): string
    {
        if (self::$pattern !== null) {
            return self::$pattern;
        }

        $names = [...array_keys(self::PROPERTIES), 'transition'];
        // Longest first: `mask-image` is not `mask` followed by something.
        usort($names, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
        $comment = '/\*.*?\*/';
        $brackets = '(\((?:[^()"\']++|' . self::STRING . '|(?-1))*+\))';
        $value = '(?:[^;{}()"\'/]++|/(?!\*)|' . self::STRING . '|' . $comment . '|' . $brackets . ')++';

        return self::$pattern =
            '~'
            . $comment
            . '(*SKIP)(*F)|'
            . self::STRING
            . '(*SKIP)(*F)|(?<![\w-])(?:(?<name>'
            . implode('|', array_map('preg_quote', $names))
            . ')(?<colon>\s*:\s*)(?<value>'
            . $value
            . ')|(?<size>'
            . self::SIZES
            . ')(?<gap>\s*:\s*)(?<stretch>stretch(?:\s*!\s*important)?))(?=\s*(?:[;}]|$))~is';
    }
}
