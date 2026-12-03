<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Decor;

use Flute\Core\Theme\ThemeCssValueSanitizer;

final class DecorCss
{
    public const PROPERTIES = [
        '--decor-border-image',
        '--decor-border-width',
        '--decor-pattern',
        '--decor-pattern-size',
        '--decor-corner-tl',
        '--decor-corner-tr',
        '--decor-corner-bl',
        '--decor-corner-br',
        '--decor-corner-size',
        '--decor-corner-inset',
        '--decor-card-overlay',
        '--decor-card-overlay-size',
    ];

    public const CORNERS = ['--decor-corner-tl', '--decor-corner-tr', '--decor-corner-bl', '--decor-corner-br'];

    public const BORDER = '--decor-border-image';

    public const PATTERN = '--decor-pattern';

    public const OVERLAY = '--decor-card-overlay';

    public const SLOTS = ['card', 'panel'];

    public const ASSETS = ['svg', 'png', 'webp', 'gif', 'jpg', 'jpeg', 'avif', 'cur', 'ico'];

    public const MAX_LENGTH = 2000;

    private const SEPARATORS = [' ', ',', '/'];

    public static function has(string $property): bool
    {
        return in_array($property, self::PROPERTIES, true);
    }

    public static function sanitize(string $property, mixed $value, string $directory, string $baseUrl): ?string
    {
        if (!self::has($property) || !is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '' || strlen($value) > self::MAX_LENGTH) {
            return null;
        }

        $parts = self::split($value);

        if ($parts === null) {
            return null;
        }

        $safe = [];

        foreach ($parts as $part) {
            if (in_array($part, self::SEPARATORS, true)) {
                $safe[] = $part;

                continue;
            }

            $piece = stripos($part, 'url(') === 0
                ? self::asset($part, $directory, $baseUrl)
                : ThemeCssValueSanitizer::sanitizeCustomProperty($property, $part);

            if ($piece === null) {
                return null;
            }

            $safe[] = $piece;
        }

        return self::join($safe);
    }

    public static function assets(array $decor): array
    {
        $files = [];

        foreach ($decor as $value) {
            if (!is_string($value)) {
                continue;
            }

            preg_match_all('/url\("([^"]+)"\)/', $value, $matches);

            foreach ($matches[1] as $url) {
                $files[(string) $url] = true;
            }
        }

        return array_keys($files);
    }

    public static function rules(array $decor, string $scope = ':root'): string
    {
        return self::vars($decor, $scope) . self::slots($decor);
    }

    public static function vars(array $decor, string $scope = ':root'): string
    {
        $declarations = [];

        foreach (self::PROPERTIES as $property) {
            if (is_string($decor[$property] ?? null)) {
                $declarations[] = $property . ':' . $decor[$property];
            }
        }

        return $declarations === [] ? '' : $scope . '{' . implode(';', $declarations) . "}\n";
    }

    public static function surfaces(string $suffix = ''): string
    {
        $selectors = [];

        foreach (self::SLOTS as $slot) {
            $selectors[] = '[data-fs-slot="' . $slot . '"]' . $suffix;
        }

        return implode(',', $selectors);
    }

    public static function slots(array $decor): string
    {
        if (array_intersect(self::PROPERTIES, array_keys($decor)) === []) {
            return '';
        }

        $css = self::surfaces() . '{position:relative;isolation:isolate;clip-path:var(--shape-clip,none)}' . "\n";

        if (array_key_exists(self::BORDER, $decor)) {
            $css .=
                self::surfaces()
                . '{border-style:solid;border-color:transparent'
                . ';border-width:var(--decor-border-width,8px)'
                . ';border-image:var(--decor-border-image)}'
                . "\n";
        }

        if (array_key_exists(self::PATTERN, $decor)) {
            $css .=
                self::surfaces()
                . '{background-image:var(--decor-pattern)'
                . ';background-size:var(--decor-pattern-size,auto)'
                . ';background-repeat:repeat}'
                . "\n";
        }

        if (array_intersect(self::CORNERS, array_keys($decor)) !== []) {
            $css .= self::corners();
        }

        if (array_key_exists(self::OVERLAY, $decor)) {
            $css .= self::overlay();
        }

        return $css;
    }

    private static function corners(): string
    {
        $inset = 'var(--decor-corner-inset,0px)';

        return (
            self::surfaces('::before')
            . '{content:"";position:absolute;inset:0;z-index:1;pointer-events:none'
            . ';background-image:var(--decor-corner-tl,none),var(--decor-corner-tr,none)'
            . ',var(--decor-corner-bl,none),var(--decor-corner-br,none)'
            . ';background-position:left '
            . $inset
            . ' top '
            . $inset
            . ',right '
            . $inset
            . ' top '
            . $inset
            . ',left '
            . $inset
            . ' bottom '
            . $inset
            . ',right '
            . $inset
            . ' bottom '
            . $inset
            . ';background-repeat:no-repeat'
            . ';background-size:var(--decor-corner-size,24px)}'
            . "\n"
        );
    }

    private static function overlay(): string
    {
        return (
            self::surfaces('::after')
            . '{content:"";position:absolute;inset:0;pointer-events:none'
            . ';background-image:var(--decor-card-overlay)'
            . ';background-size:var(--decor-card-overlay-size,cover)'
            . ';background-position:center;background-repeat:repeat}'
            . "\n"
        );
    }

    private static function split(string $value): ?array
    {
        $parts = [];
        $buffer = '';
        $depth = 0;
        $length = strlen($value);

        for ($index = 0; $index < $length; $index++) {
            $char = $value[$index];

            if ($char === '(') {
                $depth++;
            }

            if ($char === ')') {
                $depth--;

                if ($depth < 0) {
                    return null;
                }
            }

            if ($depth === 0 && ( $char === ',' || $char === '/' || trim($char) === '' )) {
                if ($buffer !== '') {
                    $parts[] = $buffer;
                    $buffer = '';
                }

                $separator = trim($char) === '' ? ' ' : $char;
                $last = end($parts);

                if ($separator === ' ') {
                    if ($parts === [] || $last === ' ' || $last === ',' || $last === '/') {
                        continue;
                    }
                } elseif ($last === ' ') {
                    array_pop($parts);
                }

                $parts[] = $separator;

                continue;
            }

            $buffer .= $char;
        }

        if ($depth !== 0) {
            return null;
        }

        if ($buffer !== '') {
            $parts[] = $buffer;
        }

        return $parts;
    }

    private static function join(array $parts): string
    {
        $css = '';

        foreach ($parts as $part) {
            $css .= match ($part) {
                ' ' => ' ',
                ',' => ', ',
                '/' => ' / ',
                default => $part,
            };
        }

        return trim($css, ' ,/');
    }

    private static function asset(string $token, string $directory, string $baseUrl): ?string
    {
        if (preg_match('/^url\(\s*(["\']?)([^"\')]*)\1\s*\)$/i', $token, $matches) !== 1) {
            return null;
        }

        $relative = trim($matches[2]);

        if ($relative === '' || str_contains($relative, '..') || str_starts_with($relative, '/')) {
            return null;
        }

        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $relative) === 1) {
            return null;
        }

        if (preg_match('#^[A-Za-z0-9][A-Za-z0-9._/-]*$#', $relative) !== 1) {
            return null;
        }

        $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));

        if (!in_array($extension, self::ASSETS, true) || !is_file($directory . '/' . $relative)) {
            return null;
        }

        return 'url("' . rtrim($baseUrl, '/') . '/' . $relative . '")';
    }
}
