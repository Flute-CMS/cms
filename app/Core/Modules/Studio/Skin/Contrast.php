<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skin;

final class Contrast
{
    public const STEP = 0.02;

    public const TRIES = 60;

    public const APCA_DELTA = 0.0005;

    private const NAMED = ['white' => '#ffffff', 'black' => '#000000'];

    private const LMS = [
        [0.4122214708, 0.5363325363, 0.0514459929],
        [0.2119034982, 0.6806995451, 0.1073969566],
        [0.0883024619, 0.2817188376, 0.6299787005],
    ];

    private const LAB = [
        [0.2104542553, 0.7936177850, -0.0040720468],
        [1.9779984951, -2.4285922050, 0.4505937099],
        [0.0259040371, 0.7827717662, -0.8086757660],
    ];

    private const CONE = [
        [1.0, 0.3963377774, 0.2158037573],
        [1.0, -0.1055613458, -0.0638541728],
        [1.0, -0.0894841775, -1.2914855480],
    ];

    private const LINEAR = [
        [4.0767416621, -3.3077115913, 0.2309699292],
        [-1.2684380046, 2.6097574011, -0.3413193965],
        [-0.0041960863, -0.7034186147, 1.7076147010],
    ];

    private const APCA = [
        'trc' => 2.4,
        'text' => 0.57,
        'background' => 0.56,
        'reverseText' => 0.62,
        'reverseBackground' => 0.65,
        'scale' => 1.14,
        'clip' => 0.1,
        'offset' => 0.027,
        'threshold' => 0.022,
        'exponent' => 1.414,
    ];

    /**
     * Name, hex, rgb[a], hsl[a] or oklch to sRGB channels in 0..1.
     *
     * @return array{0: float, 1: float, 2: float}|null
     */
    public static function rgb(string $value): ?array
    {
        $rgba = self::rgba($value);

        return $rgba === null ? null : [$rgba[0], $rgba[1], $rgba[2]];
    }

    /**
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    public static function rgba(string $value): ?array
    {
        $value = mb_strtolower(trim($value));
        $value = self::NAMED[$value] ?? $value;

        if (str_starts_with($value, '#')) {
            return self::hex(substr($value, 1));
        }

        if (preg_match('/^([a-z]+)\(([^()]*)\)$/', $value, $matches) !== 1) {
            return null;
        }

        $parts = self::parts($matches[2]);

        if (count($parts) < 3) {
            return null;
        }

        $rgb = match ($matches[1]) {
            'rgb', 'rgba' => [self::byte($parts[0]), self::byte($parts[1]), self::byte($parts[2])],
            'hsl', 'hsla' => self::hsl($parts[0]['n'], self::unit($parts[1]), self::unit($parts[2])),
            'oklch' => self::clamp(self::raw(self::fit([
                self::unit($parts[0]),
                max(0.0, $parts[1]['n']),
                $parts[2]['n'],
            ]))),
            default => null,
        };

        return $rgb === null ? null : [...$rgb, isset($parts[3]) ? self::unit($parts[3]) : 1.0];
    }

    /**
     * @param array{0: float, 1: float, 2: float, 3: float} $rgba
     * @param array{0: float, 1: float, 2: float} $background
     */
    public static function ratioOver(array $rgba, array $background): float
    {
        $alpha = $rgba[3];

        return self::ratioOf(
            [
                ( $rgba[0] * $alpha ) + ( $background[0] * ( 1 - $alpha ) ),
                ( $rgba[1] * $alpha ) + ( $background[1] * ( 1 - $alpha ) ),
                ( $rgba[2] * $alpha ) + ( $background[2] * ( 1 - $alpha ) ),
            ],
            $background,
        );
    }

    public static function inkOn(string $background): string
    {
        $dark = self::ratio('#111111', $background);

        return $dark !== null && $dark >= self::ratio('#ffffff', $background) ? '#111111' : '#ffffff';
    }

    public static function ratio(string $text, string $background): ?float
    {
        $first = self::rgb($text);
        $second = self::rgb($background);

        return $first === null || $second === null ? null : self::ratioOf($first, $second);
    }

    public static function ratioOf(array $text, array $background): float
    {
        $one = self::luminance($text);
        $two = self::luminance($background);

        return ( max($one, $two) + 0.05 ) / ( min($one, $two) + 0.05 );
    }

    public static function apca(string $text, string $background): ?float
    {
        $first = self::rgb($text);
        $second = self::rgb($background);

        return $first === null || $second === null ? null : self::apcaOf($first, $second);
    }

    public static function apcaOf(array $text, array $background): float
    {
        $ink = self::soft(self::screen($text));
        $paper = self::soft(self::screen($background));

        if (abs($paper - $ink) < self::APCA_DELTA) {
            return 0.0;
        }

        if ($paper > $ink) {
            $step = ( $paper ** self::APCA['background'] - $ink ** self::APCA['text'] ) * self::APCA['scale'];

            return $step < self::APCA['clip'] ? 0.0 : ( $step - self::APCA['offset'] ) * 100;
        }

        $step = ( $paper ** self::APCA['reverseBackground'] - $ink ** self::APCA['reverseText'] ) * self::APCA['scale'];

        return $step > -self::APCA['clip'] ? 0.0 : ( $step + self::APCA['offset'] ) * 100;
    }

    /** @return array{0: float, 1: float, 2: float} */
    public static function oklch(array $rgb): array
    {
        $lab = self::multiply(self::LAB, array_map(
            static fn(float $value): float => $value < 0 ? -( -$value ) ** ( 1 / 3 ) : $value ** ( 1 / 3 ),
            self::multiply(self::LMS, self::linear($rgb)),
        ));

        $chroma = sqrt($lab[1] ** 2 + $lab[2] ** 2);
        $hue = $chroma < 1.0e-6 ? 0.0 : fmod(rad2deg(atan2($lab[2], $lab[1])) + 360, 360);

        return [$lab[0], $chroma, $hue];
    }

    /** @return array{0: float, 1: float, 2: float} */
    public static function fit(array $lch): array
    {
        $lightness = min(1.0, max(0.0, $lch[0]));
        $chroma = max(0.0, $lch[1]);

        if (self::inGamut(self::raw([$lightness, $chroma, $lch[2]]))) {
            return [$lightness, $chroma, $lch[2]];
        }

        $low = 0.0;
        $high = $chroma;

        for ($step = 0; $step < 24; $step++) {
            $middle = ( $low + $high ) / 2;

            if (self::inGamut(self::raw([$lightness, $middle, $lch[2]]))) {
                $low = $middle;
            } else {
                $high = $middle;
            }
        }

        return [$lightness, $low, $lch[2]];
    }

    public static function css(array $lch): string
    {
        return sprintf('oklch(%s %s %s)', self::round($lch[0], 4), self::round($lch[1], 4), self::round($lch[2], 2));
    }

    public static function hexOf(array $rgb): string
    {
        $hex = '#';

        foreach ($rgb as $channel) {
            $hex .= str_pad(dechex((int) round(min(1.0, max(0.0, $channel)) * 255)), 2, '0', STR_PAD_LEFT);
        }

        return $hex;
    }

    /**
     * @param  list<array{0: string, 1: float}> $constraints
     * @return array{value: string, ratio: float, apca: float}|null
     */
    public static function fix(string $color, array $constraints): ?array
    {
        $source = self::rgb($color);
        $against = [];

        foreach ($constraints as [$value, $target]) {
            $rgb = self::rgb((string) $value);

            if ($rgb === null) {
                return null;
            }

            $against[] = [$rgb, (float) $target];
        }

        if ($source === null || $against === []) {
            return null;
        }

        $lch = self::oklch($source);
        $best = null;

        foreach ([-1, 1] as $direction) {
            $found = self::walk($lch, $against, $direction);

            if ($found !== null && ( $best === null || $found['steps'] < $best['steps'] )) {
                $best = $found;
            }
        }

        if ($best === null) {
            return null;
        }

        return [
            'value' => self::css($best['lch']),
            'ratio' => $best['ratio'],
            'apca' => self::apcaOf($against[0][0], $best['rgb']),
        ];
    }

    /**
     * @param  list<array{0: array, 1: float}> $against
     * @return array{lch: array, ratio: float, rgb: array, steps: int}|null
     */
    private static function walk(array $lch, array $against, int $direction): ?array
    {
        for ($step = 1; $step <= self::TRIES; $step++) {
            $lightness = $lch[0] + ( $direction * $step * self::STEP );

            if ($lightness < 0.0 || $lightness > 1.0) {
                return null;
            }

            $fitted = self::fit([$lightness, $lch[1], $lch[2]]);
            $rgb = self::clamp(self::raw($fitted));

            if (self::holds($against, $rgb)) {
                return [
                    'lch' => $fitted,
                    'ratio' => self::ratioOf($against[0][0], $rgb),
                    'rgb' => $rgb,
                    'steps' => $step,
                ];
            }
        }

        return null;
    }

    /** @param list<array{0: array, 1: float}> $against */
    private static function holds(array $against, array $rgb): bool
    {
        foreach ($against as [$other, $target]) {
            if (self::ratioOf($other, $rgb) < $target) {
                return false;
            }
        }

        return true;
    }

    private static function luminance(array $rgb): float
    {
        $linear = self::linear($rgb);

        return ( 0.2126 * $linear[0] ) + ( 0.7152 * $linear[1] ) + ( 0.0722 * $linear[2] );
    }

    private static function screen(array $rgb): float
    {
        return (
            ( 0.2126729 * ( $rgb[0] ** self::APCA['trc'] ) )
            + ( 0.7151522 * ( $rgb[1] ** self::APCA['trc'] ) )
            + ( 0.0721750 * ( $rgb[2] ** self::APCA['trc'] ) )
        );
    }

    private static function soft(float $luminance): float
    {
        return $luminance < self::APCA['threshold']
            ? $luminance + ( self::APCA['threshold'] - $luminance ) ** self::APCA['exponent']
            : $luminance;
    }

    private static function linear(array $rgb): array
    {
        return array_map(static fn(float $value): float => $value <= 0.04045
            ? $value / 12.92
            : ( ( $value + 0.055 ) / 1.055 ) ** 2.4, $rgb);
    }

    /** @return array{0: float, 1: float, 2: float} */
    private static function raw(array $lch): array
    {
        $cone = self::multiply(self::CONE, [
            $lch[0],
            $lch[1] * cos(deg2rad($lch[2])),
            $lch[1] * sin(deg2rad($lch[2])),
        ]);

        return array_map(
            static fn(float $value): float => $value <= 0.0031308
                ? 12.92 * $value
                : ( 1.055 * ( $value ** ( 1 / 2.4 ) ) ) - 0.055,
            self::multiply(self::LINEAR, array_map(static fn(float $value): float => $value ** 3, $cone)),
        );
    }

    private static function inGamut(array $rgb): bool
    {
        foreach ($rgb as $channel) {
            if ($channel < -0.0005 || $channel > 1.0005) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array{0: float, 1: float, 2: float} $rgb
     * @return array{0: float, 1: float, 2: float}
     */
    private static function clamp(array $rgb): array
    {
        return [min(1.0, max(0.0, $rgb[0])), min(1.0, max(0.0, $rgb[1])), min(1.0, max(0.0, $rgb[2]))];
    }

    /**
     * @param list<list<float>> $matrix 3×3
     * @param array<int, float> $vector
     * @return array{0: float, 1: float, 2: float}
     */
    private static function multiply(array $matrix, array $vector): array
    {
        $row = static fn(array $r): float => ( $r[0] * $vector[0] ) + ( $r[1] * $vector[1] ) + ( $r[2] * $vector[2] );

        return [$row($matrix[0]), $row($matrix[1]), $row($matrix[2])];
    }

    /** @return array{0: float, 1: float, 2: float, 3: float}|null */
    private static function hex(string $hex): ?array
    {
        $length = strlen($hex);

        if (preg_match('/^[0-9a-f]+$/', $hex) !== 1 || !in_array($length, [3, 4, 6, 8], true)) {
            return null;
        }

        if ($length <= 4) {
            $hex = implode('', array_map(static fn(string $digit): string => $digit . $digit, str_split($hex)));
        }

        return [
            (float) hexdec(substr($hex, 0, 2)) / 255,
            (float) hexdec(substr($hex, 2, 2)) / 255,
            (float) hexdec(substr($hex, 4, 2)) / 255,
            strlen($hex) === 8 ? (float) hexdec(substr($hex, 6, 2)) / 255 : 1.0,
        ];
    }

    /** @return array{0: float, 1: float, 2: float} */
    private static function hsl(float $hue, float $saturation, float $lightness): array
    {
        $hue = fmod(fmod($hue, 360) + 360, 360) / 360;
        $q = $lightness < 0.5
            ? $lightness * ( 1 + $saturation )
            : $lightness + $saturation - ( $lightness * $saturation );
        $p = ( 2 * $lightness ) - $q;
        $channel = static function (float $t) use ($p, $q): float {
            $t = $t < 0 ? $t + 1 : ( $t > 1 ? $t - 1 : $t );

            return match (true) {
                $t < ( 1 / 6 ) => $p + ( ( $q - $p ) * 6 * $t ),
                $t < ( 1 / 2 ) => $q,
                $t < ( 2 / 3 ) => $p + ( ( $q - $p ) * ( ( 2 / 3 ) - $t ) * 6 ),
                default => $p,
            };
        };

        return [$channel($hue + ( 1 / 3 )), $channel($hue), $channel($hue - ( 1 / 3 ))];
    }

    private static function byte(array $part): float
    {
        return min(1.0, max(0.0, $part['pct'] ? $part['n'] / 100 : $part['n'] / 255));
    }

    private static function unit(array $part): float
    {
        return min(1.0, max(0.0, $part['pct'] ? $part['n'] / 100 : $part['n']));
    }

    /** @return list<array{n: float, pct: bool}> */
    private static function parts(string $body): array
    {
        $parts = [];

        foreach (preg_split('#[\s,/]+#', trim($body)) ?: [] as $token) {
            if (preg_match('/^([+-]?(?:\d+\.?\d*|\.\d+))(%|deg|)$/', (string) $token, $matches) === 1) {
                $parts[] = ['n' => (float) $matches[1], 'pct' => $matches[2] === '%'];
            }
        }

        return $parts;
    }

    private static function round(float $value, int $precision): string
    {
        return rtrim(rtrim(number_format($value, $precision, '.', ''), '0'), '.') ?: '0';
    }
}
