<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Support;

/**
 * The look a nickname style was built with, read from the marker comment that starts its CSS; unmarked CSS is never rebuilt.
 */
final class NickStyleLook
{
    public const CUSTOM = 'custom';

    public const COLOR = 'color';

    public const GRADIENT = 'gradient';

    public const ANIMATION = 'animation';

    public const DIRECTIONS = ['90', '180', '135'];

    public const ANIMATIONS = ['shimmer', 'pulse', 'rainbow'];

    public const DEFAULTS = [
        'look' => self::COLOR,
        'solid_color' => '#8b5cf6',
        'grad_from' => '#f97316',
        'grad_to' => '#d946ef',
        'grad_dir' => '90',
        'anim' => 'shimmer',
        'anim_color' => '#d97706',
        'anim_color2' => '#fbbf24',
    ];

    private const HEX = '#[0-9a-fA-F]{3,8}';

    private const MARKER = '~^\s*/\*\s*flute:([a-z]+)((?:\s+[#0-9a-zA-Z]+)*)\s*\*/~';

    /**
     * Form values for a stored style: the look plus its controls, or `custom`.
     *
     * @return array{look: string, solid_color: string, grad_from: string, grad_to: string, grad_dir: string, anim: string, anim_color: string, anim_color2: string}
     */
    public static function parse(string $css): array
    {
        $custom = ['look' => self::CUSTOM] + self::DEFAULTS;

        if (preg_match(self::MARKER, $css, $m) !== 1) {
            return $custom;
        }

        $args = preg_split('/\s+/', trim($m[2]), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($args as $i => $arg) {
            $isColor = preg_match('/^' . self::HEX . '$/', $arg) === 1;
            // Only a gradient's third argument is not a colour.
            if ($isColor === ( $m[1] === self::GRADIENT && $i === 2 )) {
                return $custom;
            }
        }

        $parsed = match (true) {
            $m[1] === self::COLOR && count($args) === 1 => ['look' => self::COLOR, 'solid_color' => $args[0]],
            $m[1] === self::GRADIENT && count($args) === 3 && in_array($args[2], self::DIRECTIONS, true) => [
                'look' => self::GRADIENT,
                'grad_from' => $args[0],
                'grad_to' => $args[1],
                'grad_dir' => $args[2],
            ],
            $m[1] === 'shimmer' && count($args) === 2 => [
                'look' => self::ANIMATION,
                'anim' => 'shimmer',
                'anim_color' => $args[0],
                'anim_color2' => $args[1],
            ],
            $m[1] === 'pulse' && count($args) === 1 => [
                'look' => self::ANIMATION,
                'anim' => 'pulse',
                'anim_color' => $args[0],
            ],
            $m[1] === 'rainbow' && $args === [] => ['look' => self::ANIMATION, 'anim' => 'rainbow'],
            default => null,
        };

        return $parsed === null ? $custom : $parsed + self::DEFAULTS;
    }

    /** Hand-written CSS carries no marker, or the form would rebuild it on the next edit. */
    public static function stripMarker(string $css): string
    {
        return preg_match(self::MARKER, $css, $m) === 1 ? ltrim(substr($css, strlen($m[0]))) : $css;
    }
}
