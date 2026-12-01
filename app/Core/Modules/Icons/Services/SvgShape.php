<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Icons\Services;

/**
 * Icon SVG facts that every renderer shares: the colour contract (an icon
 * draws in `currentColor`, like text) and how wide its drawn shape is.
 */
final class SvgShape
{
    private const BLACK = '(?:#000(?:000)?|black|rgb\(\s*0\s*,\s*0\s*,\s*0\s*\))';

    /**
     * Black-by-default icons (Font Awesome, Simple Icons: no fill anywhere) and
     * hardcoded pure-black paint become `currentColor`, so they follow the theme.
     * Untouched: masks (black there means "cut out"), gradients, and icons that
     * paint in two or more real colours.
     */
    public static function currentColor(string $svg): string
    {
        if (stripos($svg, '<mask') !== false || stripos($svg, 'gradient') !== false) {
            return $svg;
        }

        preg_match_all(
            '/(?:fill|stroke|stop-color)\s*[=:]\s*["\']?\s*(#[0-9a-f]{3,8}|rgba?\([^)]*\)|[a-z]+)/i',
            $svg,
            $m,
        );
        $colors = array_unique(array_map('strtolower', $m[1]));
        $colors = array_filter(
            $colors,
            static fn(string $c): bool => (
                !in_array($c, ['none', 'currentcolor', 'inherit', 'transparent'], true)
                && preg_match('/^' . self::BLACK . '$/i', $c) !== 1
            ),
        );
        if (count($colors) > 1) {
            return $svg;
        }

        $svg = (string) preg_replace(
            '/\b(fill|stroke)(\s*=\s*["\']|\s*:\s*)' . self::BLACK . '(?=["\';\s])/i',
            '$1$2currentColor',
            $svg,
        );

        if (!preg_match('/^<svg\b([^>]*)>/i', $svg, $root) || preg_match('/\b(fill|stroke)\s*[=:]/i', $root[1])) {
            return $svg;
        }

        return '<svg fill="currentColor"' . substr($svg, 4);
    }

    /**
     * A wordmark: a logo spelled out in letters, drawn as a thin strip (wider
     * than 2.2:1) out of many pieces. Unreadable in a square icon cell. A wide
     * but simple glyph (minus, three dots, a double arrow) is not one, nor is a
     * stroke-drawn glyph (`fill="none"`: its bounds leave out the stroke width).
     */
    public static function isWordmark(string $svg): bool
    {
        if (preg_match('/\sfill\s*=\s*["\']none["\']/i', $svg) === 1) {
            return false;
        }
        $box = self::pathBox($svg);

        return (
            $box !== null
            && $box[4] >= 5
            && ( $box[3] - $box[1] ) > 0
            && ( ( $box[2] - $box[0] ) / ( $box[3] - $box[1] ) ) > 2.2
        );
    }

    /**
     * Bounds over every `<path d>`; control points count, so it errs larger.
     * ponytail: plain tokenizer — svgo-packed arc flags ("a1 1 0 011 1") misread; fine for a heuristic.
     *
     * @return array{0: float, 1: float, 2: float, 3: float, 4: int}|null minX, minY, maxX, maxY, subpaths
     */
    private static function pathBox(string $svg): ?array
    {
        if (
            !preg_match_all('/<path\b[^>]*\sd\s*=\s*"([^"]+)"/i', $svg, $paths)
            || stripos($svg, 'transform') !== false
            || preg_match('/<(?:circle|rect|ellipse|polygon|polyline|line|use|text|image)\b/i', $svg) === 1
        ) {
            return null;
        }

        /** @var list<float> $xs */
        $xs = [];
        /** @var list<float> $ys */
        $ys = [];
        $subpaths = 0;
        $arity = ['M' => 2, 'L' => 2, 'T' => 2, 'H' => 1, 'V' => 1, 'C' => 6, 'S' => 4, 'Q' => 4, 'A' => 7];

        foreach ($paths[1] as $d) {
            $tok = [];
            preg_match_all('/[MmLlHhVvCcSsQqTtAaZz]|-?(?:\d+\.?\d*|\.\d+)(?:e[-+]?\d+)?/i', $d, $tok);
            $x = $y = $sx = $sy = 0.0;
            $cmd = '';
            /** @var list<float> $a */
            $a = [];
            foreach ($tok[0] ?? [] as $t) {
                if (!is_numeric($t)) {
                    $cmd = $t;
                    $a = [];
                    if ($cmd === 'Z' || $cmd === 'z') {
                        $x = $sx;
                        $y = $sy;
                    }
                    continue;
                }
                $a[] = (float) $t;
                $up = strtoupper($cmd);
                if (count($a) < ( $arity[$up] ?? PHP_INT_MAX )) {
                    continue;
                }
                $ox = $cmd !== $up ? $x : 0.0;
                $oy = $cmd !== $up ? $y : 0.0;
                if ($up === 'H') {
                    $x = $ox + $a[0];
                } elseif ($up === 'V') {
                    $y = $oy + $a[0];
                } elseif ($up === 'A') {
                    // An arc may bulge past its ends: pad both ends by the radius (errs squarer).
                    $nx = $ox + $a[5];
                    $ny = $oy + $a[6];
                    $r = min(max(abs($a[0]), abs($a[1])), max(abs($nx - $x), abs($ny - $y)));
                    array_push($xs, min($x, $nx) - $r, max($x, $nx) + $r);
                    array_push($ys, min($y, $ny) - $r, max($y, $ny) + $r);
                    $x = $nx;
                    $y = $ny;
                } else {
                    for ($i = 0; $i < count($a); $i += 2) {
                        $xs[] = $ox + $a[$i];
                        $ys[] = $oy + $a[$i + 1];
                    }
                    $x = $ox + $a[count($a) - 2];
                    $y = $oy + $a[count($a) - 1];
                }
                $xs[] = $x;
                $ys[] = $y;
                if ($up === 'M') {
                    $subpaths++;
                    $sx = $x;
                    $sy = $y;
                    $cmd = $cmd === 'm' ? 'l' : 'L';
                }
                $a = [];
            }
        }

        if ($xs === [] || $ys === []) {
            return null;
        }

        return [min($xs), min($ys), max($xs), max($ys), $subpaths];
    }
}
