<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skin;

use Flute\Core\Theme\ThemeCssValueSanitizer;

final class SkinSchema
{
    public const SCHEMES = ['light', 'dark'];

    public const TYPE_COLOR = 'color';

    public const TYPE_ENUM = 'enum';

    public const TYPE_FONT = 'font';

    public const TYPE_GRADIENT = 'gradient';

    public const TYPE_IMAGE = 'image';

    public const REASON_UNKNOWN_TOKEN = 'unknown_token';

    public const REASON_UNKNOWN_SCHEME = 'unknown_scheme';

    public const REASON_INVALID_VALUE = 'invalid_value';

    private const TOKENS = [
        'background' => ['type' => self::TYPE_COLOR],
        'foreground' => ['type' => self::TYPE_COLOR],
        'surface' => ['type' => self::TYPE_COLOR],
        'surface.secondary' => ['type' => self::TYPE_COLOR],
        'accent' => ['type' => self::TYPE_COLOR],
        'accent.foreground' => ['type' => self::TYPE_COLOR],
        'muted' => ['type' => self::TYPE_COLOR],
        'border' => ['type' => self::TYPE_COLOR],
        'separator' => ['type' => self::TYPE_COLOR],
        'success' => ['type' => self::TYPE_COLOR],
        'success.foreground' => ['type' => self::TYPE_COLOR],
        'warning' => ['type' => self::TYPE_COLOR],
        'warning.foreground' => ['type' => self::TYPE_COLOR],
        'danger' => ['type' => self::TYPE_COLOR],
        'danger.foreground' => ['type' => self::TYPE_COLOR],
        'background.type' => [
            'type' => self::TYPE_ENUM,
            'options' => SkinBackground::TYPES,
            'scheme' => true,
        ],
        'background.gradient' => ['type' => self::TYPE_GRADIENT, 'scheme' => true],
        'background.image' => ['type' => self::TYPE_IMAGE, 'scheme' => true],
        'radius.scale' => ['type' => self::TYPE_ENUM, 'options' => ['none', 's', 'm', 'l', 'full']],
        'density' => ['type' => self::TYPE_ENUM, 'options' => ['compact', 'normal', 'airy']],
        'surface.style' => ['type' => self::TYPE_ENUM, 'options' => ['flat', 'bordered', 'elevated', 'glass']],
        'shape' => ['type' => self::TYPE_ENUM, 'options' => ['rounded', 'stepped', 'beveled']],
        'elevation' => ['type' => self::TYPE_ENUM, 'options' => ['none', 'soft', 'strong']],
        'font.body' => ['type' => self::TYPE_FONT],
        'font.display' => ['type' => self::TYPE_FONT],
        'type.scale' => ['type' => self::TYPE_ENUM, 'options' => ['compact', 'normal', 'large']],
        'motion' => ['type' => self::TYPE_ENUM, 'options' => ['none', 'subtle', 'lively']],
        'motion.speed' => ['type' => self::TYPE_ENUM, 'options' => ['slow', 'normal', 'fast']],
    ];

    public static function keys(): array
    {
        return array_keys(self::TOKENS);
    }

    public static function tokens(): array
    {
        $tokens = [];

        foreach (self::keys() as $raw) {
            $key = (string) $raw;
            $tokens[$key] = [
                'type' => (string) self::type($key),
                'options' => self::options($key),
                'scheme' => self::isSchemeAware($key),
                'css' => self::cssProperty($key),
            ];
        }

        return $tokens;
    }

    public static function has(string $key): bool
    {
        return isset(self::TOKENS[$key]);
    }

    public static function type(string $key): ?string
    {
        return self::has($key) ? self::TOKENS[$key]['type'] : null;
    }

    /** @return list<string> */
    public static function options(string $key): array
    {
        return self::has($key) ? self::TOKENS[$key]['options'] ?? [] : [];
    }

    public static function isSchemeAware(string $key): bool
    {
        return self::has($key) && ( self::TOKENS[$key]['scheme'] ?? self::type($key) === self::TYPE_COLOR );
    }

    public static function isBranch(mixed $value): bool
    {
        return is_array($value) && array_intersect(array_keys($value), self::SCHEMES) !== [];
    }

    public static function cssProperty(string $key): string
    {
        if (!self::has($key)) {
            throw new \InvalidArgumentException("Unknown skin token '{$key}'.");
        }

        return '--' . str_replace('.', '-', $key);
    }

    public static function sift(array $values, array &$dropped): array
    {
        $clean = [];

        foreach ($values as $rawKey => $value) {
            $key = self::label($rawKey);

            if (!is_string($rawKey) || !self::has($key)) {
                $dropped[] = ['key' => $key, 'reason' => self::REASON_UNKNOWN_TOKEN];

                continue;
            }

            if (self::isSchemeAware($key) && self::isBranch($value)) {
                $branch = self::siftBranch($key, $value, $dropped);

                if ($branch !== []) {
                    $clean[$key] = $branch;
                }

                continue;
            }

            $safe = self::sanitize($key, $value);

            if ($safe === null) {
                $dropped[] = ['key' => $key, 'reason' => self::REASON_INVALID_VALUE];

                continue;
            }

            $clean[$key] = $safe;
        }

        return $clean;
    }

    public static function validate(array $values): array
    {
        $dropped = [];
        $clean = self::sift($values, $dropped);

        return ['values' => $clean, 'dropped' => $dropped];
    }

    public static function canonical(array $values): array
    {
        $dropped = [];
        $clean = self::sift($values, $dropped);
        $canonical = [];

        foreach (self::keys() as $raw) {
            $key = (string) $raw;

            if (!array_key_exists($key, $clean)) {
                continue;
            }

            $canonical[$key] = is_array($clean[$key]) ? self::collapse($clean[$key]) : (string) $clean[$key];
        }

        return $canonical;
    }

    public static function branch(mixed $value): array
    {
        if ($value === []) {
            return [];
        }

        if (!self::isBranch($value)) {
            return array_fill_keys(self::SCHEMES, $value);
        }

        $branch = [];

        foreach (self::SCHEMES as $scheme) {
            if (array_key_exists($scheme, $value)) {
                $branch[$scheme] = $value[$scheme];
            }
        }

        return $branch;
    }

    public static function collapse(array $branch): array|string
    {
        $branch = self::branch($branch);

        if (count($branch) !== count(self::SCHEMES)) {
            return $branch;
        }

        $first = reset($branch);

        foreach ($branch as $value) {
            if ($value !== $first) {
                return $branch;
            }
        }

        return is_array($first) ? $first : (string) $first;
    }

    private static function siftBranch(string $key, array $value, array &$dropped): array
    {
        $branch = [];

        foreach ($value as $rawScheme => $schemeValue) {
            $scheme = self::label($rawScheme);

            if (!in_array($scheme, self::SCHEMES, true)) {
                $dropped[] = ['key' => $key . '.' . $scheme, 'reason' => self::REASON_UNKNOWN_SCHEME];

                continue;
            }

            $safe = self::sanitize($key, $schemeValue);

            if ($safe === null) {
                $dropped[] = ['key' => $key . '.' . $scheme, 'reason' => self::REASON_INVALID_VALUE];

                continue;
            }

            $branch[$scheme] = $safe;
        }

        return self::branch($branch);
    }

    private static function sanitize(string $key, mixed $value): array|string|null
    {
        if (self::type($key) === self::TYPE_GRADIENT) {
            return SkinBackground::gradient($value);
        }

        if (self::type($key) === self::TYPE_IMAGE) {
            return SkinBackground::image($value);
        }

        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (self::type($key) === self::TYPE_ENUM) {
            return in_array($value, self::options($key), true) ? $value : null;
        }

        return ThemeCssValueSanitizer::sanitizeCustomProperty(self::cssProperty($key), $value);
    }

    private static function label(mixed $key): string
    {
        return is_scalar($key) ? (string) $key : gettype($key);
    }
}
