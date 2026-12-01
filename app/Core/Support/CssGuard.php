<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

final class CssGuard
{
    public const BLOCKED = [
        '@import',
        '@charset',
        'expression(',
        'behavior:',
        '-moz-binding',
        'javascript:',
        'vbscript:',
        'image-set(',
        'image(',
        'cross-fade(',
        'src(',
        'element(',
    ];

    public static function decode(string $css): string
    {
        return (string) preg_replace_callback(
            '/\\\\(?:([0-9a-f]{1,6})(?:\r\n|[ \t\n\r\f])?|(\r\n|[\n\r\f])|(.))/is',
            static function (array $m): string {
                if ($m[1] !== '') {
                    return mb_chr((int) hexdec($m[1]), 'UTF-8') ?: "\u{FFFD}";
                }

                return ( $m[2] ?? '' ) !== '' ? '' : $m[3] ?? '';
            },
            $css,
        );
    }

    public static function blocked(string $css, bool $svg = false): bool
    {
        $probe = strtolower((string) preg_replace(
            '/[\x00-\x20\x7F]+/',
            '',
            self::decode((string) preg_replace('#/\*.*?(\*/|$)#s', '', $css)),
        ));

        // Legit properties that end in "behavior:" would trip the IE `behavior:` needle.
        $probe = (string) preg_replace(
            '/(?<![a-z0-9-])(?:overscroll-behavior(?:-[a-z]+)?|scroll-behavior):/',
            '',
            $probe,
        );

        foreach (self::BLOCKED as $needle) {
            if (str_contains($probe, $needle)) {
                return true;
            }
        }

        return !self::urlsLocal($probe, $svg);
    }

    public static function localUrl(string $raw, bool $svg = false): bool
    {
        $value = strtolower((string) preg_replace('/[\x00-\x20\x7F]+/', '', trim($raw, " \t\n\r\f\"'")));
        $images = $svg ? 'png|gif|webp|jpe?g|svg\+xml' : 'png|gif|webp|jpe?g';

        if ($value === '' || preg_match('#^data:image/(?:' . $images . ')[;,]#', $value) === 1) {
            return true;
        }

        return preg_match('~^[/\\\\]{2}~', $value) !== 1 && preg_match('~^[a-z][a-z0-9+.\-]*:~', $value) !== 1;
    }

    private static function urlsLocal(string $probe, bool $svg): bool
    {
        preg_match_all('/url\(([^)]*)\)?/', $probe, $matches);

        foreach ($matches[1] as $raw) {
            if (!self::localUrl($raw, $svg)) {
                return false;
            }
        }

        return true;
    }
}
