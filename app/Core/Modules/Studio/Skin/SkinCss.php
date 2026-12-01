<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skin;

final class SkinCss
{
    public const BACKGROUND_KEYS = ['background.type', 'background.gradient', 'background.image'];

    public const BODY_RULE =
        'body{background-color:var(--background)}'
            . "\n"
            . 'body::after{content:"";position:fixed;inset:0;z-index:-1;pointer-events:none;'
            . 'background-image:var(--background-layer,none);background-position:center;'
            . 'background-repeat:var(--background-repeat,no-repeat);'
            . 'background-size:var(--background-size,auto);opacity:var(--background-opacity,1)}';

    public const REDUCED_MOTION = '@media (prefers-reduced-motion:reduce){:root{--motion:none}}';

    // Elevation is emitted for both schemes: a black ring vanishes on a dark page, a foreground one flips with it.
    private const RING_SOFT = 'color-mix(in srgb,var(--foreground) 9%,transparent)';
    private const RING_STRONG = 'color-mix(in srgb,var(--foreground) 14%,transparent)';

    public const ELEVATION = [
        'none' => [
            '--shadow-small' => 'none',
            '--shadow-medium' => 'none',
            '--shadow-large' => 'none',
            '--shadow-popover' => 'none',
            '--overlay-shadow' => 'none',
        ],
        'soft' => [
            '--shadow-small' => '0 1px 3px rgba(0,0,0,0.08)',
            '--shadow-medium' => '0 2px 8px rgba(0,0,0,0.08)',
            '--shadow-large' => '0 4px 20px rgba(0,0,0,0.08)',
            '--shadow-popover' => '0 0 0 1px ' . self::RING_SOFT . ',0 8px 16px -4px rgba(0,0,0,0.08)',
            '--overlay-shadow' =>
                '0 0 0 1px ' . self::RING_SOFT . ',0 2px 8px 0 rgba(0,0,0,0.06),0 14px 28px 0 rgba(0,0,0,0.08)',
        ],
        'strong' => [
            '--shadow-small' => '0 2px 6px rgba(0,0,0,0.18)',
            '--shadow-medium' => '0 6px 16px rgba(0,0,0,0.20)',
            '--shadow-large' => '0 12px 40px rgba(0,0,0,0.24)',
            '--shadow-popover' => '0 0 0 1px ' . self::RING_STRONG . ',0 12px 24px -6px rgba(0,0,0,0.22)',
            '--overlay-shadow' =>
                '0 0 0 1px ' . self::RING_STRONG . ',0 4px 12px 0 rgba(0,0,0,0.18),0 24px 48px 0 rgba(0,0,0,0.28)',
        ],
    ];

    public const SPEED = ['slow' => '0.32s', 'normal' => '0.2s', 'fast' => '0.12s'];

    /** `--radius` feeds the kit (`--radius-xl…3xl`, `--field-radius`), `--radius-1…6` the theme's own steps; `m` is the theme default. */
    public const RADIUS = [
        'none' => [
            '--radius' => '0px',
            '--radius-1' => '0',
            '--radius-2' => '0',
            '--radius-3' => '0',
            '--radius-4' => '0',
            '--radius-5' => '0',
            '--radius-6' => '0',
        ],
        's' => [
            '--radius' => '0.25rem',
            '--radius-1' => '2px',
            '--radius-2' => '2px',
            '--radius-3' => '3px',
            '--radius-4' => '4px',
            '--radius-5' => '6px',
            '--radius-6' => '8px',
        ],
        'm' => [
            '--radius' => '0.5rem',
            '--radius-1' => '3px',
            '--radius-2' => '4px',
            '--radius-3' => '6px',
            '--radius-4' => '8px',
            '--radius-5' => '12px',
            '--radius-6' => '16px',
        ],
        'l' => [
            '--radius' => '0.75rem',
            '--radius-1' => '4px',
            '--radius-2' => '6px',
            '--radius-3' => '9px',
            '--radius-4' => '12px',
            '--radius-5' => '18px',
            '--radius-6' => '24px',
        ],
        'full' => [
            '--radius' => '1rem',
            '--radius-1' => '6px',
            '--radius-2' => '8px',
            '--radius-3' => '12px',
            '--radius-4' => '16px',
            '--radius-5' => '24px',
            '--radius-6' => '32px',
            '--field-radius' => '9999px',
        ],
    ];

    public const SHAPE = [
        'rounded' => ['--shape-clip' => 'none'],
        'stepped' => [
            '--shape-clip' =>
                'polygon('
                    . '0 8px,4px 8px,4px 4px,8px 4px,8px 0,'
                    . 'calc(100% - 8px) 0,calc(100% - 8px) 4px,calc(100% - 4px) 4px,calc(100% - 4px) 8px,100% 8px,'
                    . '100% calc(100% - 8px),calc(100% - 4px) calc(100% - 8px),calc(100% - 4px) calc(100% - 4px),'
                    . 'calc(100% - 8px) calc(100% - 4px),calc(100% - 8px) 100%,'
                    . '8px 100%,8px calc(100% - 4px),4px calc(100% - 4px),4px calc(100% - 8px),0 calc(100% - 8px))',
        ],
        'beveled' => [
            '--shape-clip' => 'polygon(12px 0,100% 0,100% calc(100% - 12px),calc(100% - 12px) 100%,0 100%,0 12px)',
        ],
    ];

    public static function of(string $key, mixed $value): array
    {
        $property = SkinSchema::cssProperty($key);

        return match ($key) {
            'background.type' => [
                $property => (string) $value,
                '--page-gradient' => 'none',
                '--background-layer' => match ((string) $value) {
                    'gradient' => 'var(--background-gradient, none)',
                    'image' => 'var(--background-image, none)',
                    default => 'none',
                },
            ],
            'background' => is_array($value) ? [] : [$property => (string) $value] + self::logo((string) $value),
            'background.gradient' => [$property => SkinBackground::gradientCss($value)],
            'background.image' => SkinBackground::imageDeclarations($value),
            'elevation' => [$property => (string) $value] + ( self::ELEVATION[(string) $value] ?? [] ),
            'shape' => [$property => (string) $value] + ( self::SHAPE[(string) $value] ?? [] ),
            'radius.scale' => [$property => (string) $value] + ( self::RADIUS[(string) $value] ?? [] ),
            'motion.speed' => [
                $property => (string) $value,
                '--transition' => self::SPEED[(string) $value] ?? self::SPEED['normal'],
            ],
            default => is_array($value) ? [] : [$property => (string) $value],
        };
    }

    /**
     * Which site logo the page shows, by how dark this palette's background really is, not by the scheme's name:
     * a skin may paint the light scheme dark. `initial` lets the logo fall back to its own display.
     *
     * @return array<string, string>
     */
    public static function logo(string $background): array
    {
        if (Contrast::rgb($background) === null) {
            return [];
        }

        $dark = Contrast::inkOn($background) === '#ffffff';

        return [
            '--logo-dark-display' => $dark ? 'initial' : 'none',
            '--logo-light-display' => $dark ? 'none' : 'initial',
        ];
    }

    public static function block(array $declarations): string
    {
        $parts = [];

        foreach ($declarations as $property => $value) {
            $parts[] = (string) $property . ':' . (string) $value;
        }

        return implode(';', $parts);
    }

    public static function paintsBackground(array $canonical): bool
    {
        return array_intersect_key($canonical, array_flip(self::BACKGROUND_KEYS)) !== [];
    }
}
