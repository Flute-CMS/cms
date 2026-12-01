<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Media;

/**
 * Gate before any decode of an uploaded image: a decoder allocates width × height × 4 bytes whatever the file weighs.
 * A 48 KB PNG of 20000 × 20000 can exhaust memory, so only the header is read here.
 */
final class ImagePixels
{
    public const DEFAULT_MEGAPIXELS = 40;

    /** Pixels the header declares; null when the file is not an image PHP can read. */
    public static function of(string $path): ?int
    {
        $size = @getimagesize($path);

        return $size === false ? null : $size[0] * $size[1];
    }

    /** `app.image_max_megapixels`, in pixels. */
    public static function limit(): int
    {
        $megapixels = function_exists('config')
            ? (int) config('app.image_max_megapixels', self::DEFAULT_MEGAPIXELS)
            : self::DEFAULT_MEGAPIXELS;

        return max(1, $megapixels) * 1_000_000;
    }

    /** False for a file that is not an image as well: nothing to decode either way. */
    public static function fits(string $path): bool
    {
        $pixels = self::of($path);

        return $pixels !== null && $pixels <= self::limit();
    }

    /** {@see fits()} for bytes already in memory (a download, a data: URL) before `imagecreatefromstring()`. */
    public static function fitsBytes(string $bytes): bool
    {
        $size = $bytes === '' ? false : @getimagesizefromstring($bytes);

        return $size !== false && ( $size[0] * $size[1] ) <= self::limit();
    }
}
