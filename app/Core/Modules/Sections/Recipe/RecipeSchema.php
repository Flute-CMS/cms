<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Recipe;

final class RecipeSchema
{
    public const LAYOUT = 'layout';

    public const STYLE = 'style';

    public const GROUPS = [
        self::LAYOUT => [AxisSchema::WIDTH, AxisSchema::RHYTHM, AxisSchema::MEDIA, AxisSchema::ALIGN],
        self::STYLE => [
            AxisSchema::SURFACE,
            AxisSchema::RADIUS,
            AxisSchema::TITLE_SCALE,
            AxisSchema::DIVIDER,
            AxisSchema::EFFECT,
        ],
    ];

    public const RATIOS = ['even', '60-40', '70-30', '30-70'];

    public const VERSION_ZERO = '0.0.0';

    private const KEY_PATTERN = '/^[a-z0-9]+(?:[.\/-][a-z0-9]+)*$/i';

    private const VERSION_PATTERN = '/^\d{1,4}(?:\.\d{1,4}){0,2}$/';

    public static function groupOf(string $axis): ?string
    {
        foreach (self::GROUPS as $group => $axes) {
            if (in_array($axis, $axes, true)) {
                return (string) $group;
            }
        }

        return null;
    }

    public static function flatten(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $flat = [];

        foreach ($raw as $key => $value) {
            if (isset(self::GROUPS[$key]) && is_array($value)) {
                foreach ($value as $axis => $axisValue) {
                    $flat[(string) $axis] = $axisValue;
                }

                continue;
            }

            $flat[(string) $key] = $value;
        }

        return $flat;
    }

    public static function group(array $flat): array
    {
        $grouped = [];

        foreach (self::GROUPS as $group => $axes) {
            $slice = [];

            foreach ($axes as $axis) {
                if (array_key_exists($axis, $flat)) {
                    $slice[$axis] = $flat[$axis];
                }
            }

            if ($slice !== []) {
                $grouped[$group] = $slice;
            }
        }

        return $grouped;
    }

    public static function overrides(mixed $raw, ?array $allowed = null): array
    {
        return self::group(AxisSchema::validate(self::flatten($raw), $allowed));
    }

    public static function preset(mixed $raw): ?array
    {
        if (!is_array($raw)) {
            return null;
        }

        $key = $raw['key'] ?? null;
        if (!is_string($key) || mb_strlen($key) > 80 || preg_match(self::KEY_PATTERN, $key) !== 1) {
            return null;
        }

        $version = $raw['version'] ?? null;

        return [
            'key' => $key,
            'version' => is_string($version) && preg_match(self::VERSION_PATTERN, $version) === 1
                ? $version
                : self::VERSION_ZERO,
        ];
    }

    public static function ratio(mixed $raw): string
    {
        return is_string($raw) && in_array($raw, self::RATIOS, true) ? $raw : self::RATIOS[0];
    }
}
