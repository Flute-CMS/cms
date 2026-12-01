<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Media;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Pixel facts and the crop for one library file; without GD the crop is unavailable and the picker hides it.
 *
 * ponytail: GD only. Imagick-only hosts get no crop; add an Imagick branch in
 * crop() if one ever shows up.
 */
final class ImageFile
{
    /** Formats a crop re-encodes without losing what the original had (animation, vectors). */
    public const CROP_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    public static function canCrop(): bool
    {
        return function_exists('imagecrop') && function_exists('imagecreatefromstring');
    }

    /**
     * Cut a rectangle (source pixels, clamped to the image) into a temp file of
     * the same format. The caller moves it into the library and deletes it.
     */
    public static function crop(string $path, string $ext, int $x, int $y, int $width, int $height): string
    {
        if (!self::canCrop()) {
            throw new MediaException('media.errors.no_image_lib', [], 501);
        }

        if (!in_array($ext, self::CROP_EXTENSIONS, true) || $ext === 'webp' && !function_exists('imagewebp')) {
            throw new MediaException('media.errors.crop_type');
        }

        $image = ImagePixels::fits($path) ? @imagecreatefromstring((string) @file_get_contents($path)) : false;

        if ($image === false) {
            throw new MediaException('media.errors.invalid');
        }

        $x = max(0, min($x, imagesx($image) - 1));
        $y = max(0, min($y, imagesy($image) - 1));
        $rect = [
            'x' => $x,
            'y' => $y,
            'width' => max(1, min($width, imagesx($image) - $x)),
            'height' => max(1, min($height, imagesy($image) - $y)),
        ];
        $cut = imagecrop($image, $rect);

        if ($cut === false) {
            throw new MediaException('media.errors.invalid');
        }

        $tmp = (string) tempnam(sys_get_temp_dir(), 'flute-crop-');
        imagesavealpha($cut, true);
        $written = match ($ext) {
            'png' => imagepng($cut, $tmp, 9),
            'webp' => imagewebp($cut, $tmp, 90),
            default => imagejpeg($cut, $tmp, 90),
        };

        if (!$written) {
            @unlink($tmp);

            throw new MediaException('media.errors.storage', [], 500);
        }

        return $tmp;
    }

    /** @mago-ignore analysis:non-existent-class-like,invalid-method-access,mixed-argument — Symfony is outside the analyser's view */
    public static function isSvg(UploadedFile $file): bool
    {
        $mime = (string) $file->getMimeType();

        if (!in_array($mime, ['image/svg+xml', 'text/xml', 'application/xml', 'text/plain', 'text/html'], true)) {
            return false;
        }

        $head = (string) @file_get_contents($file->getPathname(), false, null, 0, 4096);

        return preg_match('/<svg[\s>]/i', $head) === 1;
    }

    /** @return array{0: int, 1: int} width and height, [0, 0] when unknown */
    public static function size(string $path, string $ext): array
    {
        if ($ext !== 'svg') {
            $size = @getimagesize($path);

            return $size === false ? [0, 0] : [(int) $size[0], (int) $size[1]];
        }

        $head = (string) @file_get_contents($path, false, null, 0, 2048);

        $m = $a = $b = [];

        if (preg_match(
            '/<svg[^>]*\bviewBox="[\d.\-]+[\s,]+[\d.\-]+[\s,]+(\d+)(?:\.\d+)?[\s,]+(\d+)(?:\.\d+)?"/i',
            $head,
            $m,
        )) {
            return [(int) $m[1], (int) $m[2]];
        }

        $w = preg_match('/<svg[^>]*\bwidth="([\d.]+)(?:px)?"/i', $head, $a) ? (int) $a[1] : 0;
        $h = preg_match('/<svg[^>]*\bheight="([\d.]+)(?:px)?"/i', $head, $b) ? (int) $b[1] : 0;

        return [$w, $h];
    }
}
