<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Core\Modules\Studio\Skin\Contrast;

/**
 * Per-theme legible variants of a profile brand hue: clamp lightness into a band
 * that reads on dark and light surfaces. Pure + stateless.
 */
final class ProfileColorService
{
    /** Legible lightness band [min, max] per theme background. */
    private const BANDS = [
        'dark' => [56.0, 84.0],
        'light' => [28.0, 50.0],
    ];

    public static function isValidHex(string $hex): bool
    {
        return preg_match('/^#[0-9A-Fa-f]{6}$/', $hex) === 1;
    }

    /** Adjust a base hex so it reads on the given theme ('dark'|'light'). */
    public static function adjust(string $hex, string $scheme): ?string
    {
        $channels = self::hexToHsl($hex);
        if ($channels === null) {
            return null;
        }

        [$min, $max] = self::BANDS[$scheme] ?? self::BANDS['dark'];
        $lightness = max($min, min($max, $channels['l']));
        $saturation = $channels['s'] > 0.0 ? max($channels['s'], 12.0) : 0.0;

        // HSL lightness is not perceived brightness: yellow-green at L=50 is still unreadable on
        // white. Walk lightness toward the readable side until large text reaches 3:1 contrast.
        $background = $scheme === 'light' ? '#ffffff' : '#1a1b1e';
        $step = $scheme === 'light' ? -2.0 : 2.0;
        $out = self::hslToHex($channels['h'], $saturation, $lightness);
        while (self::contrast($out, $background) < 3.0 && $lightness > 0.0 && $lightness < 100.0) {
            $lightness = max(0.0, min(100.0, $lightness + $step));
            $out = self::hslToHex($channels['h'], $saturation, $lightness);
        }

        return $out;
    }

    /** WCAG contrast ratio of two #rrggbb colours. */
    public static function contrast(string $a, string $b): float
    {
        return Contrast::ratio($a, $b) ?? 1.0;
    }

    /** @return array{dark: string, light: string}|null */
    public static function variants(?string $hex): ?array
    {
        if (!is_string($hex) || !self::isValidHex($hex)) {
            return null;
        }

        $dark = self::adjust($hex, 'dark');
        $light = self::adjust($hex, 'light');

        if ($dark === null || $light === null) {
            return null;
        }

        return ['dark' => $dark, 'light' => $light];
    }

    /**
     * Discord-style profile theme from one brand hex (and optional second).
     * One color → primary + derived secondary (darker/muted). Two colors → both used.
     *
     * @return array{
     *   primary: string,
     *   secondary: string,
     *   name: array{dark: string, light: string},
     *   surface: array{dark: string, light: string},
     *   surface2: array{dark: string, light: string}
     * }|null
     */
    public static function theme(?string $primary, ?string $secondary = null): ?array
    {
        if (!is_string($primary) || !self::isValidHex($primary)) {
            return null;
        }

        $name = self::variants($primary);
        if ($name === null) {
            return null;
        }

        $sec = is_string($secondary) && self::isValidHex($secondary) ? $secondary : self::deriveSecondary($primary);

        if ($sec === null) {
            $sec = $primary;
        }

        // Card gradient wash: both chosen colors stay visible top→bottom while
        // keeping body text legible (deeper mix toward the theme background).
        $surfaceDark = self::mixToward($primary, '#141517', 0.62) ?? '#232428';
        $surfaceLight = self::mixToward($primary, '#f2f3f5', 0.72) ?? '#f2f3f5';
        $surface2Dark = self::mixToward($sec, '#141517', 0.70) ?? $surfaceDark;
        $surface2Light = self::mixToward($sec, '#ebecef', 0.76) ?? $surfaceLight;

        return [
            'primary' => $primary,
            'secondary' => $sec,
            'name' => $name,
            'surface' => [
                'dark' => $surfaceDark,
                'light' => $surfaceLight,
            ],
            'surface2' => [
                'dark' => $surface2Dark,
                'light' => $surface2Light,
            ],
        ];
    }

    /** Darker, slightly desaturated companion hue for single-color themes. */
    public static function deriveSecondary(string $hex): ?string
    {
        $hsl = self::hexToHsl($hex);
        if ($hsl === null) {
            return null;
        }

        $s = max(8.0, $hsl['s'] * 0.72);
        $l = max(12.0, min(42.0, $hsl['l'] * 0.55));

        return self::hslToHex($hsl['h'], $s, $l);
    }

    /** Mix $from toward $to by $amount (0..1). */
    public static function mixToward(string $from, string $to, float $amount): ?string
    {
        if (!self::isValidHex($from) || !self::isValidHex($to)) {
            return null;
        }

        $amount = max(0.0, min(1.0, $amount));
        $a = 1.0 - $amount;
        $fr = hexdec(substr($from, 1, 2));
        $fg = hexdec(substr($from, 3, 2));
        $fb = hexdec(substr($from, 5, 2));
        $tr = hexdec(substr($to, 1, 2));
        $tg = hexdec(substr($to, 3, 2));
        $tb = hexdec(substr($to, 5, 2));

        return sprintf(
            '#%02x%02x%02x',
            (int) round(( $fr * $a ) + ( $tr * $amount )),
            (int) round(( $fg * $a ) + ( $tg * $amount )),
            (int) round(( $fb * $a ) + ( $tb * $amount )),
        );
    }

    /** @return array{h: float, s: float, l: float}|null */
    private static function hexToHsl(string $hex): ?array
    {
        if (!self::isValidHex($hex)) {
            return null;
        }

        $rn = hexdec(substr($hex, 1, 2)) / 255;
        $gn = hexdec(substr($hex, 3, 2)) / 255;
        $bn = hexdec(substr($hex, 5, 2)) / 255;
        $max = max($rn, $gn, $bn);
        $min = min($rn, $gn, $bn);
        $l = ( $max + $min ) / 2;

        if ($max === $min) {
            return ['h' => 0.0, 's' => 0.0, 'l' => $l * 100];
        }

        $d = $max - $min;
        $s = $l > 0.5 ? $d / ( 2 - $max - $min ) : $d / ( $max + $min );
        if ($max === $rn) {
            $h = ( ( $gn - $bn ) / $d ) + ( $gn < $bn ? 6 : 0 );
        } elseif ($max === $gn) {
            $h = ( ( $bn - $rn ) / $d ) + 2;
        } else {
            $h = ( ( $rn - $gn ) / $d ) + 4;
        }

        return ['h' => $h * 60, 's' => $s * 100, 'l' => $l * 100];
    }

    private static function hslToHex(float $h, float $s, float $l): string
    {
        $h = fmod(fmod($h, 360) + 360, 360) / 360;
        $s = max(0.0, min(100.0, $s)) / 100;
        $l = max(0.0, min(100.0, $l)) / 100;

        if ($s === 0.0) {
            $r = $g = $b = $l;
        } else {
            $q = $l < 0.5 ? $l * ( 1 + $s ) : $l + $s - ( $l * $s );
            $p = ( 2 * $l ) - $q;
            $r = self::hueToRgb($p, $q, $h + ( 1 / 3 ));
            $g = self::hueToRgb($p, $q, $h);
            $b = self::hueToRgb($p, $q, $h - ( 1 / 3 ));
        }

        return sprintf('#%02x%02x%02x', (int) round($r * 255), (int) round($g * 255), (int) round($b * 255));
    }

    private static function hueToRgb(float $p, float $q, float $t): float
    {
        if ($t < 0) {
            $t += 1;
        }
        if ($t > 1) {
            $t -= 1;
        }
        if ($t < ( 1 / 6 )) {
            return $p + ( ( $q - $p ) * 6 * $t );
        }
        if ($t < ( 1 / 2 )) {
            return $q;
        }
        if ($t < ( 2 / 3 )) {
            return $p + ( ( $q - $p ) * ( ( 2 / 3 ) - $t ) * 6 );
        }

        return $p;
    }
}
