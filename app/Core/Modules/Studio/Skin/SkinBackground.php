<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skin;

use Flute\Core\Storage\PublicFiles;
use Flute\Core\Theme\ThemeCssValueSanitizer;

final class SkinBackground
{
    public const TYPES = ['solid', 'gradient', 'image'];

    public const SHAPES = ['linear', 'radial'];

    public const FITS = ['cover', 'tile'];

    public const MIN_STOPS = 2;

    public const MAX_STOPS = 4;

    public const MEDIA_ROOT = '/assets/uploads/';

    public const MEDIA_PATTERN = '#^/assets/uploads/[A-Za-z0-9][A-Za-z0-9._-]*\.(?:avif|gif|jpe?g|png|svg|webp)$#i';

    public static function gradient(mixed $value): ?array
    {
        if (!is_array($value)) {
            return null;
        }

        $type = self::word($value['type'] ?? null);
        $angle = self::number($value['angle'] ?? 0, 0.0, 360.0);
        $stops = self::stops($value['stops'] ?? null);

        if (!in_array($type, self::SHAPES, true) || $angle === null || $stops === null) {
            return null;
        }

        return ['type' => $type, 'angle' => $angle, 'stops' => $stops];
    }

    public static function image(mixed $value): ?array
    {
        if (!is_array($value)) {
            return null;
        }

        $raw = self::text($value['url'] ?? null);
        $url = $raw === '' ? '' : self::media($raw);
        $fit = self::word($value['fit'] ?? null);
        $opacity = self::number($value['opacity'] ?? 100, 0.0, 100.0);

        if ($url === null || !in_array($fit, self::FITS, true) || $opacity === null) {
            return null;
        }

        return ['url' => $url, 'fit' => $fit, 'opacity' => $opacity];
    }

    public static function gradientCss(mixed $value): string
    {
        $gradient = self::gradient($value);

        if ($gradient === null) {
            return 'none';
        }

        $stops = [];

        foreach ($gradient['stops'] as $stop) {
            $stops[] = $stop['color'] . ' ' . $stop['pos'] . '%';
        }

        return $gradient['type'] === 'radial'
            ? 'radial-gradient(circle, ' . implode(', ', $stops) . ')'
            : 'linear-gradient(' . $gradient['angle'] . 'deg, ' . implode(', ', $stops) . ')';
    }

    public static function imageDeclarations(mixed $value): array
    {
        $image = self::image($value);

        if ($image === null || $image['url'] === '') {
            return [];
        }

        $tile = $image['fit'] === 'tile';

        return [
            '--background-image' => 'url("' . ( PublicFiles::address($image['url']) ?? $image['url'] ) . '")',
            '--background-size' => $tile ? 'auto' : 'cover',
            '--background-repeat' => $tile ? 'repeat' : 'no-repeat',
            '--background-opacity' => self::decimal($image['opacity'] / 100),
        ];
    }

    private static function stops(mixed $value): ?array
    {
        if (!is_array($value) || count($value) < self::MIN_STOPS || count($value) > self::MAX_STOPS) {
            return null;
        }

        $stops = [];

        foreach ($value as $raw) {
            if (!is_array($raw)) {
                return null;
            }

            $color = ThemeCssValueSanitizer::sanitizeCustomProperty(
                '--background-gradient',
                self::text($raw['color'] ?? null),
            );
            $pos = self::number($raw['pos'] ?? null, 0.0, 100.0);

            if ($color === null || $pos === null) {
                return null;
            }

            $stops[] = ['color' => $color, 'pos' => $pos];
        }

        return $stops;
    }

    private static function media(string $url): ?string
    {
        if ($url === '' || str_contains($url, '..')) {
            return null;
        }

        $path = '/' . ltrim($url, '/');

        if (str_contains($path, '//')) {
            return null;
        }

        return preg_match(self::MEDIA_PATTERN, $path) === 1 ? $path : null;
    }

    private static function number(mixed $value, float $min, float $max): ?int
    {
        $text = self::text($value);

        if (!is_numeric($text)) {
            return null;
        }

        $number = (float) $text;

        return $number < $min || $number > $max ? null : (int) round($number);
    }

    private static function decimal(float $number): string
    {
        $text = rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');

        return $text === '' || $text === '-' ? '0' : $text;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) || is_int($value) || is_float($value) ? trim((string) $value) : '';
    }

    private static function word(mixed $value): string
    {
        return strtolower(self::text($value));
    }
}
