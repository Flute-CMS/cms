<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use Flute\Core\Support\Media\ImagePixels;
use Imagick;
use RuntimeException;

/**
 * Writes a WebP copy of a JPEG or PNG with what PHP itself has: GD, or Imagick where GD
 * was built without WebP. Throws when neither can — the caller keeps the original.
 */
final class WebP
{
    private const QUALITY = 85;

    public static function convert(string $from, string $to): void
    {
        if (!ImagePixels::fits($from)) {
            throw new RuntimeException("WebP: {$from} is not an image, or has more pixels than may be decoded");
        }

        if (function_exists('imagewebp') && function_exists('imagecreatefromstring')) {
            $image = @imagecreatefromstring((string) file_get_contents($from));

            if ($image === false) {
                throw new RuntimeException("WebP: {$from} is not an image GD can read");
            }

            // A palette image has no alpha channel to keep, and WebP is written from true colour only.
            imagepalettetotruecolor($image);
            imagealphablending($image, false);
            imagesavealpha($image, true);
            $written = imagewebp($image, $to, self::QUALITY);
        } elseif (class_exists(Imagick::class) && Imagick::queryFormats('WEBP') !== []) {
            // The first frame only: the pixel gate measured one, and a WebP copy is a still.
            $image = new Imagick($from . '[0]');
            // GD writes pixels only; Imagick would carry EXIF and profiles over, payloads included.
            $image->stripImage();
            $image->setImageFormat('webp');
            $image->setImageCompressionQuality(self::QUALITY);
            $written = $image->writeImage($to);
            $image->clear();
        } else {
            throw new RuntimeException('WebP: neither GD nor Imagick can write it on this server');
        }

        // An empty file is what a failed write leaves behind; served, it would be a broken picture.
        if (!$written || !is_file($to) || filesize($to) === 0) {
            @unlink($to);

            throw new RuntimeException("WebP: could not write {$to}");
        }
    }
}
