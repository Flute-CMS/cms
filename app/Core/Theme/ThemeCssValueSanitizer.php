<?php

declare(strict_types = 1);

namespace Flute\Core\Theme;

final class ThemeCssValueSanitizer
{
    private const STRUCTURED_KEYS = [
        '--gradient-stops',
        '--emoji-settings',
    ];

    public static function sanitizeCustomProperty(string $key, mixed $value): ?string
    {
        if (!self::isSafeCustomPropertyName($key) || is_array($value) || is_object($value)) {
            return null;
        }

        $value = trim((string) $value);
        if ($value === '' || strlen($value) > 5000 || self::containsForbiddenCssToken($value)) {
            return null;
        }

        if (self::isSimpleCssValue($value) || self::isSafeCssFunctionValue($value) || self::isSafeFontStack($value)) {
            return $value;
        }

        return null;
    }

    public static function sanitizeThemeColors(array $colors): array
    {
        $sanitized = [];

        foreach ($colors as $key => $value) {
            if (!is_string($key) || !self::isSafeCustomPropertyName($key)) {
                throw new \InvalidArgumentException("Invalid CSS custom property '{$key}'.");
            }

            if (in_array($key, self::STRUCTURED_KEYS, true)) {
                $sanitized[$key] = self::sanitizeStructuredValue($key, $value);

                continue;
            }

            $safeValue = self::sanitizeCustomProperty($key, $value);
            if ($safeValue === null) {
                throw new \InvalidArgumentException("Unsafe CSS value for '{$key}'.");
            }

            $sanitized[$key] = $safeValue;
        }

        return $sanitized;
    }

    private static function isSafeCustomPropertyName(string $key): bool
    {
        return preg_match('/^--[a-z0-9-]+$/i', $key) === 1;
    }

    private static function containsForbiddenCssToken(string $value): bool
    {
        return (
            preg_match('/[<>{};\\\\]|\\/\\*|\\*\\/|expression\\s*\\(|javascript\\s*:|@import|behavior\\s*:/i', $value)
            === 1
        );
    }

    private static function isSimpleCssValue(string $value): bool
    {
        if (preg_match('/^#[0-9a-f]{3,8}$/i', $value) === 1) {
            return true;
        }

        if (preg_match('/^-?(?:\\d+|\\d*\\.\\d+)(?:px|rem|em|%|vh|vw|vmin|vmax|deg|s|ms)?$/i', $value) === 1) {
            return true;
        }

        if (preg_match('/^[a-z][a-z0-9-]*$/i', $value) === 1) {
            return true;
        }

        return false;
    }

    private static function isSafeCssFunctionValue(string $value): bool
    {
        if (preg_match('/^url\\("data:image\\/svg\\+xml,[a-z0-9%._~!$&\'()*+,=:@\\/-]*"\\)$/i', $value) === 1) {
            return true;
        }

        $allowedFunctions = '(?:rgb|rgba|hsl|hsla|hwb|lab|lch|oklab|oklch|var|calc|min|max|clamp|color-mix|linear-gradient|radial-gradient|conic-gradient|grayscale|sepia|saturate|hue-rotate|brightness)';
        if (preg_match('/^' . $allowedFunctions . '\\([a-z0-9\\s#.,%+\\-*\\/\'"()]+\\)$/i', $value) !== 1) {
            return false;
        }

        return substr_count($value, '(') === substr_count($value, ')');
    }

    private static function isSafeFontStack(string $value): bool
    {
        return preg_match('/^[a-z0-9\\s\'",-]+$/i', $value) === 1;
    }

    private static function sanitizeStructuredValue(string $key, mixed $value): mixed
    {
        if ($key === '--gradient-stops') {
            return self::sanitizeGradientStops($value);
        }

        if ($key === '--emoji-settings') {
            return is_array($value) || is_string($value) ? $value : [];
        }

        return $value;
    }

    private static function sanitizeGradientStops(mixed $value): array|string
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \InvalidArgumentException("Unsafe CSS value for '--gradient-stops'.");
            }

            $value = $decoded;
        }

        if (!is_array($value)) {
            throw new \InvalidArgumentException("Unsafe CSS value for '--gradient-stops'.");
        }

        foreach ($value as $index => $stop) {
            if (!is_array($stop)) {
                throw new \InvalidArgumentException("Unsafe gradient stop at index {$index}.");
            }

            if (
                isset($stop['color'])
                && self::sanitizeCustomProperty('--gradient-stop-color', $stop['color']) === null
            ) {
                throw new \InvalidArgumentException("Unsafe gradient stop color at index {$index}.");
            }
        }

        return $value;
    }
}
