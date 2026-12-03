<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Recipe;

final class AxisSchema
{
    public const WIDTH = 'width';

    public const RHYTHM = 'rhythm';

    public const MEDIA = 'media';

    public const ALIGN = 'align';

    public const SURFACE = 'surface';

    public const RADIUS = 'radius';

    public const TITLE_SCALE = 'titleScale';

    public const DIVIDER = 'divider';

    public const EFFECT = 'effect';

    public const AXES = [
        self::WIDTH => ['narrow', 'normal', 'wide', 'full'],
        self::RHYTHM => ['s', 'm', 'l', 'xl'],
        self::MEDIA => ['none', 'top', 'side', 'background'],
        self::ALIGN => ['start', 'center'],
        self::SURFACE => ['none', 'soft', 'accent'],
        self::RADIUS => ['s', 'm', 'l'],
        self::TITLE_SCALE => ['m', 'l', 'xl'],
        self::DIVIDER => ['none', 'line', 'slope'],
        self::EFFECT => ['none', 'reveal'],
    ];

    public const DEFAULTS = [
        self::WIDTH => 'normal',
        self::RHYTHM => 'm',
        self::MEDIA => 'none',
        self::ALIGN => 'start',
        self::SURFACE => 'none',
        self::RADIUS => 'm',
        self::TITLE_SCALE => 'l',
        self::DIVIDER => 'none',
        self::EFFECT => 'none',
    ];

    public const ATTRIBUTES = [
        self::WIDTH => 'data-width',
        self::RHYTHM => 'data-rhythm',
        self::MEDIA => 'data-media',
        self::ALIGN => 'data-align',
        self::SURFACE => 'data-surface',
        self::RADIUS => 'data-radius',
        self::TITLE_SCALE => 'data-title',
        self::DIVIDER => 'data-divider',
        self::EFFECT => 'data-effect',
    ];

    public const IMAGE_KEY = 'image';

    public const MEDIA_NEEDS_IMAGE = ['top', 'side', 'background'];

    public const MEDIA_NEEDS_ROOM = ['side', 'background'];

    public const SLOT_OWNED = [self::WIDTH, self::RHYTHM, self::DIVIDER];

    public const CONTEXT_SHAPE = 'shape';

    public const CONTEXT_SLOT = 'slot';

    public static function keys(): array
    {
        return array_keys(self::AXES);
    }

    public static function has(string $axis): bool
    {
        return isset(self::AXES[$axis]);
    }

    public static function options(string $axis): array
    {
        return self::AXES[$axis] ?? [];
    }

    public static function attribute(string $axis): string
    {
        return self::ATTRIBUTES[$axis] ?? '';
    }

    public static function defaultOf(string $axis): string
    {
        return self::DEFAULTS[$axis] ?? '';
    }

    public static function only(string ...$axes): array
    {
        return self::order($axes);
    }

    public static function without(string ...$axes): array
    {
        return self::order(array_diff(self::keys(), $axes));
    }

    public static function order(array $allowed): array
    {
        $clean = [];

        foreach (self::keys() as $axis) {
            if (in_array($axis, $allowed, true)) {
                $clean[] = $axis;
            }
        }

        return $clean;
    }

    public static function validate(array $style, ?array $allowed = null): array
    {
        $clean = [];

        foreach (self::AXES as $axis => $options) {
            if ($allowed !== null && !in_array($axis, $allowed, true)) {
                continue;
            }

            $value = $style[$axis] ?? null;
            if (is_string($value) && in_array($value, $options, true)) {
                $clean[$axis] = $value;
            }
        }

        return $clean;
    }

    public static function resolve(array $style, array $allowed, array $settings = [], array $context = []): array
    {
        $clean = self::validate($style, $allowed);
        $out = [];

        foreach (self::order($allowed) as $axis) {
            $out[$axis] = $clean[$axis] ?? self::DEFAULTS[$axis];
        }

        if (isset($out[self::MEDIA])) {
            if (!self::hasImage($settings)) {
                $out[self::MEDIA] = 'none';
            } elseif (
                !empty($context[self::CONTEXT_SLOT]) && in_array($out[self::MEDIA], self::MEDIA_NEEDS_ROOM, true)
            ) {
                $out[self::MEDIA] = 'top';
            }
        }

        // Text over a picture is centred unless the block says where it goes.
        if (
            isset($out[self::MEDIA], $out[self::ALIGN])
            && $out[self::MEDIA] === 'background'
            && !isset($clean[self::ALIGN])
        ) {
            $out[self::ALIGN] = 'center';
        }

        return $out;
    }

    public static function available(string $axis, array $settings = [], array $context = []): array
    {
        if (!self::has($axis)) {
            return [];
        }

        if ($axis === self::RADIUS && !empty($context[self::CONTEXT_SHAPE])) {
            return [];
        }

        if (in_array($axis, self::SLOT_OWNED, true) && !empty($context[self::CONTEXT_SLOT])) {
            return [];
        }

        if ($axis === self::ALIGN && ( $context[self::MEDIA] ?? null ) === 'background') {
            return [];
        }

        if ($axis !== self::MEDIA) {
            return self::AXES[$axis];
        }

        if (!self::hasImage($settings)) {
            return [];
        }

        $options = [];
        foreach (self::AXES[self::MEDIA] as $option) {
            if (empty($context[self::CONTEXT_SLOT]) || !in_array($option, self::MEDIA_NEEDS_ROOM, true)) {
                $options[] = $option;
            }
        }

        return count($options) > 1 ? $options : [];
    }

    public static function panel(array $allowed, array $settings = [], array $style = [], array $context = []): array
    {
        $resolved = self::resolve($style, $allowed, $settings, $context);
        $context[self::MEDIA] = $resolved[self::MEDIA] ?? 'none';

        $panel = [];
        foreach (self::order($allowed) as $axis) {
            $options = self::available($axis, $settings, $context);
            if ($options !== []) {
                $panel[$axis] = $options;
            }
        }

        return $panel;
    }

    public static function hasImage(array $settings): bool
    {
        $image = $settings[self::IMAGE_KEY] ?? null;

        return is_string($image) && trim($image) !== '';
    }
}
