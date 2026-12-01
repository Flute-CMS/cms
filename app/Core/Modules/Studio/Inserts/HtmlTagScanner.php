<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Inserts;

/**
 * One forward pass over response bytes: a flat element list with byte offsets,
 * so inserts are spliced into the original string and nothing is re-serialized.
 * Browser-lenient on purpose — broken markup yields a best-effort tree, never an
 * exception. Attributes and text are read on demand, only for the few elements
 * a matcher looks at.
 *
 * Element: `{tag, openStart, openEnd, closeStart, closeEnd, parent, depth}`;
 * for void / self-closed / never-closed elements `closeStart === closeEnd`.
 */
final class HtmlTagScanner
{
    public const TEXT_MAX = 80;

    private const NAME = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-_:.';

    private const VOID = [
        'area' => true,
        'base' => true,
        'br' => true,
        'col' => true,
        'embed' => true,
        'hr' => true,
        'img' => true,
        'input' => true,
        'link' => true,
        'meta' => true,
        'param' => true,
        'source' => true,
        'track' => true,
        'wbr' => true,
    ];

    private const RAW = [
        'script' => true,
        'style' => true,
        'textarea' => true,
        'title' => true,
        'xmp' => true,
        'iframe' => true,
        'noembed' => true,
        'noframes' => true,
    ];

    private const CLOSES_P = [
        'p' => true,
        'div' => true,
        'ul' => true,
        'ol' => true,
        'dl' => true,
        'table' => true,
        'section' => true,
        'article' => true,
        'aside' => true,
        'header' => true,
        'footer' => true,
        'nav' => true,
        'main' => true,
        'form' => true,
        'pre' => true,
        'blockquote' => true,
        'figure' => true,
        'fieldset' => true,
        'hr' => true,
        'h1' => true,
        'h2' => true,
        'h3' => true,
        'h4' => true,
        'h5' => true,
        'h6' => true,
        'address' => true,
        'details' => true,
        'figcaption' => true,
        'menu' => true,
    ];

    /** Start tag => open elements it implicitly ends while they sit on top of the stack. */
    private const IMPLIED = [
        'li' => ['li' => true, 'p' => true],
        'dt' => ['dt' => true, 'dd' => true, 'p' => true],
        'dd' => ['dt' => true, 'dd' => true, 'p' => true],
        'tr' => ['tr' => true, 'td' => true, 'th' => true],
        'td' => ['td' => true, 'th' => true],
        'th' => ['td' => true, 'th' => true],
        'option' => ['option' => true],
        'optgroup' => ['option' => true, 'optgroup' => true],
        'tbody' => ['tr' => true, 'td' => true, 'th' => true, 'tbody' => true, 'thead' => true],
        'tfoot' => ['tr' => true, 'td' => true, 'th' => true, 'tbody' => true, 'thead' => true],
    ];

    /**
     * @return list<array{tag: string, openStart: int, openEnd: int, closeStart: int, closeEnd: int, parent: int, depth: int}>
     */
    public static function scan(string $html): array
    {
        $len = strlen($html);
        /** @var list<string> $tags */
        $tags = [];
        /** @var list<array{0: int, 1: int, 2: int, 3: int}> $opens openStart, openEnd, parent, depth */
        $opens = [];
        /** @var array<int, array{0: int, 1: int}> $closes closeStart, closeEnd of elements that close past their start tag */
        $closes = [];
        /** @var list<int> $stack */
        $stack = [];
        $pos = 0;

        while ($pos < $len) {
            $lt = strpos($html, '<', $pos);

            if ($lt === false) {
                break;
            }

            $next = ( $lt + 1 ) < $len ? $html[$lt + 1] : '';

            if ($next === '!' || $next === '?') {
                $pos = self::skipMarkup($html, $lt, $len);

                continue;
            }

            if ($next === '/') {
                $pos = self::closeTag($html, $lt, $len, $tags, $closes, $stack);

                continue;
            }

            if (!ctype_alpha($next)) {
                $pos = $lt + 1;

                continue;
            }

            $nameLen = strspn($html, self::NAME, $lt + 1);
            $tag = strtolower(substr($html, $lt + 1, $nameLen));
            $gt = self::tagEnd($html, $lt + 1 + $nameLen, $len);
            $openEnd = min($gt + 1, $len);

            if (isset(self::IMPLIED[$tag]) || isset(self::CLOSES_P[$tag])) {
                $implied = self::IMPLIED[$tag] ?? ['p' => true];

                while ($stack !== [] && isset($implied[$tags[$stack[count($stack) - 1]]])) {
                    $closes[(int) array_pop($stack)] = [$lt, $lt];
                }
            }

            $index = count($tags);
            $tags[] = $tag;
            $opens[] = [$lt, $openEnd, $stack === [] ? -1 : $stack[count($stack) - 1], count($stack)];
            $pos = $openEnd;

            if (isset(self::VOID[$tag]) || $gt < $len && $html[$gt - 1] === '/') {
                continue;
            }

            if (isset(self::RAW[$tag])) {
                $closes[$index] = self::rawEnd($html, $tag, $openEnd, $len);
                $pos = $closes[$index][1];

                continue;
            }

            $stack[] = $index;
        }

        foreach ($stack as $open) {
            $closes[$open] = [$len, $len];
        }

        $els = [];

        foreach ($tags as $i => $tag) {
            [$openStart, $openEnd, $parent, $depth] = $opens[$i];
            [$closeStart, $closeEnd] = $closes[$i] ?? [$openEnd, $openEnd];
            $els[] = [
                'tag' => $tag,
                'openStart' => $openStart,
                'openEnd' => $openEnd,
                'closeStart' => $closeStart,
                'closeEnd' => $closeEnd,
                'parent' => $parent,
                'depth' => $depth,
            ];
        }

        return $els;
    }

    public static function isVoid(string $tag): bool
    {
        return isset(self::VOID[$tag]);
    }

    /**
     * @param array{tag: string, openStart: int, openEnd: int, closeStart: int, closeEnd: int, parent: int, depth: int} $element
     * @return array<string, string> lower-cased names, entity-decoded values, first occurrence wins
     */
    public static function attributes(string $html, array $element): array
    {
        $from = $element['openStart'] + 1 + strlen($element['tag']);
        $raw = substr($html, $from, max(0, $element['openEnd'] - $from));
        $out = [];
        $matches = [];

        if (
            $raw === ''
            || !preg_match_all(
                '/([^\s"\'>\/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?/',
                $raw,
                $matches,
                PREG_SET_ORDER,
            )
        ) {
            return $out;
        }

        foreach ($matches as $parts) {
            $name = strtolower($parts[1]);

            if ($name !== '' && !isset($out[$name])) {
                $value = ( $parts[2] ?? '' ) . ( $parts[3] ?? '' ) . ( $parts[4] ?? '' );
                $out[$name] = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        return $out;
    }

    /**
     * Text directly inside the element (children skipped), whitespace collapsed,
     * cut to TEXT_MAX characters — the same shape the canvas client computes.
     *
     * @param list<array{tag: string, openStart: int, openEnd: int, closeStart: int, closeEnd: int, parent: int, depth: int}> $els
     */
    public static function ownText(string $html, array $els, int $index): string
    {
        $el = $els[$index] ?? null;

        if ($el === null || isset(self::RAW[$el['tag']])) {
            return '';
        }

        $text = '';
        $cursor = $el['openEnd'];
        $count = count($els);

        for ($j = $index + 1; $j < $count && $els[$j]['openStart'] < $el['closeStart']; $j++) {
            if ($els[$j]['parent'] === $index) {
                $text .= substr($html, $cursor, $els[$j]['openStart'] - $cursor);
                $cursor = $els[$j]['closeEnd'];
            }

            if (strlen($text) > ( self::TEXT_MAX * 6 )) {
                break;
            }
        }

        if ($cursor < $el['closeStart'] && strlen($text) <= ( self::TEXT_MAX * 6 )) {
            $text .= substr($html, $cursor, $el['closeStart'] - $cursor);
        }

        return self::normalizeText(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public static function normalizeText(string $text): string
    {
        $text = trim(preg_replace('/[\s\x{a0}]+/u', ' ', $text) ?? '');

        return mb_substr($text, 0, self::TEXT_MAX);
    }

    private static function skipMarkup(string $html, int $lt, int $len): int
    {
        if (substr_compare($html, '<!--', $lt, 4) === 0) {
            if (substr_compare($html, '<!-->', $lt, 5) === 0) {
                return $lt + 5;
            }

            $end = strpos($html, '-->', $lt + 4);

            return $end === false ? $len : $end + 3;
        }

        if (substr_compare($html, '<![CDATA[', $lt, 9) === 0) {
            $end = strpos($html, ']]>', $lt + 9);

            return $end === false ? $len : $end + 3;
        }

        $end = strpos($html, '>', $lt + 2);

        return $end === false ? $len : $end + 1;
    }

    /**
     * Pops up to the matching open element; everything left open above it ends
     * where its parent's end tag starts. A stray end tag is ignored.
     *
     * @param list<string> $tags
     * @param array<int, array{0: int, 1: int}> $closes
     * @param list<int> $stack
     */
    private static function closeTag(string $html, int $lt, int $len, array $tags, array &$closes, array &$stack): int
    {
        $nameLen = strspn($html, self::NAME, $lt + 2);
        $tag = strtolower(substr($html, $lt + 2, $nameLen));
        $gt = strpos($html, '>', $lt + 2);
        $end = $gt === false ? $len : $gt + 1;

        if ($tag === '') {
            return $end;
        }

        for ($i = count($stack) - 1; $i >= 0; $i--) {
            if ($tags[$stack[$i]] !== $tag) {
                continue;
            }

            while (count($stack) > ( $i + 1 )) {
                $closes[(int) array_pop($stack)] = [$lt, $lt];
            }

            $closes[(int) array_pop($stack)] = [$lt, $end];

            break;
        }

        return $end;
    }

    /** Index of the `>` ending a start tag; a quote delimits a value only right after `=`. */
    private static function tagEnd(string $html, int $i, int $len): int
    {
        $start = $i;

        while (true) {
            $i += strcspn($html, '>"\'', $i);

            if ($i >= $len) {
                return $len;
            }

            $quote = $html[$i];

            if ($quote === '>') {
                return $i;
            }

            $j = $i - 1;
            while ($j > $start && ctype_space($html[$j])) {
                $j--;
            }

            if ($html[$j] !== '=') {
                $i++;

                continue;
            }

            $close = strpos($html, $quote, $i + 1);

            if ($close === false) {
                return $len;
            }

            $i = $close + 1;
        }
    }

    /** @return array{0: int, 1: int} */
    private static function rawEnd(string $html, string $tag, int $from, int $len): array
    {
        $needle = '</' . $tag;

        while (true) {
            $at = stripos($html, $needle, $from);

            if ($at === false) {
                break;
            }

            $next = $at + strlen($needle);
            $after = $next < $len ? $html[$next] : '>';

            if ($after === '>' || $after === '/' || ctype_space($after)) {
                $gt = strpos($html, '>', $at);

                return [$at, $gt === false ? $len : $gt + 1];
            }

            $from = $at + 1;
        }

        return [$len, $len];
    }
}
