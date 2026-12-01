<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Concerns\Uploads;

use Exception;
use Flute\Core\Support\Media\AnimatedImages;
use Flute\Core\Support\Media\ImagePixels;
use Flute\Core\Support\WebP;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;

trait HandlesImageUploads
{
    /**
     * @param int $maxSize Maximum file size in megabytes
     * @return string|null Path to the uploaded file or null in case of an error
     */
    public function uploadImage(UploadedFile $file, int $maxSize): ?string
    {
        $safeFilename = bin2hex(random_bytes(16));
        $extension = $file->guessExtension();
        $mimeType = $this->checkedImageType($file, $maxSize);

        if (in_array($mimeType, ['image/jpeg', 'image/png'], true) && config('app.convert_to_webp')) {
            $webpFileName = $safeFilename . '.webp';
            $webpFilePath = $this->getTargetDirectory() . '/' . $webpFileName;

            try {
                // Writing WebP is the re-encode: only decoded pixels reach it, so the original is never rewritten first.
                $this->filesystem->mkdir($this->getTargetDirectory());
                WebP::convert($file->getPathname(), $webpFilePath);
                // Storing an upload consumes it, as moving it does below.
                $this->filesystem->remove($file->getPathname());

                $this->persistToDisk('assets/uploads/' . $webpFileName, $webpFilePath);

                return 'assets/uploads/' . $webpFileName;
            } catch (Throwable $e) {
                // The original is stored instead, cleaned below like any image that is not converted.
                $this->logger->error('WebP conversion failed: ' . $e->getMessage());
                $this->filesystem->remove($webpFilePath);
            }
        }

        $this->reencodeImage($file->getPathname(), $mimeType);

        $fileName = $safeFilename . '.' . $extension;
        $file->move($this->getTargetDirectory(), $fileName);

        $this->persistToDisk('assets/uploads/' . $fileName, $this->getTargetDirectory() . '/' . $fileName);

        return 'assets/uploads/' . $fileName;
    }

    /**
     * Like {@see uploadImage()} without publishing: returns the clean bytes, never bytes it could not re-encode.
     * @param int $maxSizeMb Maximum file size in megabytes
     * @throws Exception not an allowed image, too large, or the image cannot be re-encoded here (no GD)
     */
    public function sanitizeImage(UploadedFile $file, int $maxSizeMb): string
    {
        $mimeType = $this->checkedImageType($file, $maxSizeMb);

        $copy = tempnam(sys_get_temp_dir(), 'flute-img');
        if ($copy === false || !copy($file->getPathname(), $copy)) {
            throw new Exception('The image could not be read.');
        }

        try {
            if (!$this->reencodeImage($copy, $mimeType)) {
                throw new Exception('The image could not be re-encoded.');
            }

            return (string) file_get_contents($copy);
        } finally {
            @unlink($copy);
        }
    }

    /**
     * Like {@see sanitizeImage()}, but an animated GIF or WebP keeps its frames: GD would decode only the first one,
     * so its structure is walked instead and everything but the frames is dropped.
     *
     * @param int $maxSizeMb Maximum file size in megabytes
     * @return array{bytes: string, mime: string, animated: bool}
     * @throws Exception not an allowed image, too large, malformed, or a still one that cannot be re-encoded here
     */
    public function sanitizeAnimatedImage(UploadedFile $file, int $maxSizeMb): array
    {
        $mimeType = $this->checkedImageType($file, $maxSizeMb);
        $bytes = (string) file_get_contents($file->getPathname());
        $gif = $mimeType === 'image/gif' ? AnimatedImages::cleanGif($bytes) : null;
        $animated = match (true) {
            $gif !== null && $gif['frames'] > 1 => $gif['bytes'],
            $mimeType === 'image/webp' && AnimatedImages::isAnimatedWebp($bytes) => self::animatedWebpWithoutMetadata(
                $bytes,
            ),
            default => false,
        };
        if ($animated === null) {
            throw new Exception('Uploaded file is not a valid image.');
        }

        return (
            $animated === false
                ? ['bytes' => $this->sanitizeImage($file, $maxSizeMb), 'mime' => $mimeType, 'animated' => false]
                : ['bytes' => $animated, 'mime' => $mimeType, 'animated' => true]
        );
    }

    /** @return string the image type found in the file's content */
    private function checkedImageType(UploadedFile $file, int $maxSize): string
    {
        $this->validateOriginalName($file->getClientOriginalName());
        $this->validateFileSize($file, $maxSize);

        $mimeType = $file->getMimeType();

        if (
            !in_array($mimeType, self::IMAGE_MIME_TYPES, true)
            || !in_array($file->guessExtension(), self::IMAGE_EXTENSIONS, true)
        ) {
            throw new Exception('Invalid image file type.');
        }

        $pixels = ImagePixels::of($file->getPathname());
        if ($pixels === null) {
            throw new Exception('Uploaded file is not a valid image.');
        }

        // Before anything decodes it: the decoder's memory is not held by memory_limit.
        if ($pixels > ImagePixels::limit()) {
            throw new Exception((string) __('validator.image_pixels', [
                'max' => intdiv(ImagePixels::limit(), 1_000_000),
            ]));
        }

        return $mimeType;
    }

    /**
     * Re-encodes from decoded pixels to strip injected payloads (EXIF, comments, polyglot data).
     *
     * @return bool false when the file was left as it came: no GD, a GD build without this format, an animated WebP
     *              (only its EXIF and XMP removed)
     * @throws Exception GD is here and cannot decode it: a valid header over a body that is not that image
     */
    private function reencodeImage(string $path, string $mimeType): bool
    {
        if (!function_exists('imagecreatefromstring')) {
            // No GD (some hosts): stored without re-encode; magic bytes and dimensions were already checked upstream.
            $this->logger->warning('FileUploader: GD unavailable — image not re-encoded');

            return false;
        }

        $bytes = @file_get_contents($path);
        $image = $bytes === false || $bytes === '' ? false : @imagecreatefromstring($bytes);

        if ($image === false) {
            if (!self::gdReads($mimeType)) {
                $this->logger->warning("FileUploader: {$mimeType} cannot be decoded by this GD build — not re-encoded");

                return false;
            }

            $animated = self::animatedWebpWithoutMetadata((string) $bytes);
            if ($animated === null) {
                throw new Exception('Uploaded file is not a valid image.');
            }

            if (file_put_contents($path, $animated) === false) {
                throw new Exception('The image could not be written.');
            }

            return false;
        }

        switch ($mimeType) {
            case 'image/jpeg':
                imagejpeg($image, $path, 90);

                break;
            case 'image/png':
                imagesavealpha($image, true);
                // Level 9 takes twice as long as 6 for a file under 1% smaller.
                imagepng($image, $path, 6);

                break;
            case 'image/gif':
                imagegif($image, $path);

                break;
            case 'image/webp':
                imagewebp($image, $path, 90);

                break;
        }

        return true;
    }

    private static function gdReads(string $mimeType): bool
    {
        $type = match ($mimeType) {
            'image/jpeg' => IMG_JPG,
            'image/png' => IMG_PNG,
            'image/gif' => IMG_GIF,
            'image/webp' => IMG_WEBP,
            default => 0,
        };

        return ( imagetypes() & $type ) !== 0;
    }

    /**
     * GD decodes no animated WebP, so one is kept undecoded only when it is nothing but WebP chunks (RIFF size of the
     * file, known chunks, nothing trailing); its EXIF and XMP go, as a re-encode drops them: they carry GPS and device.
     */
    private static function animatedWebpWithoutMetadata(string $bytes): ?string
    {
        $length = strlen($bytes);
        if (
            $length < 30
            || substr($bytes, 0, 4) !== 'RIFF'
            || substr($bytes, 8, 8) !== 'WEBPVP8X'
            || ( ord($bytes[20]) & 0x02 ) === 0
            || ( self::uint32($bytes, 4) + 8 ) !== $length
        ) {
            return null;
        }

        $kept = '';
        $at = 12;
        while (( $at + 8 ) <= $length) {
            $type = substr($bytes, $at, 4);
            if (!in_array($type, ['VP8X', 'ICCP', 'ANIM', 'ANMF', 'EXIF', 'XMP '], true)) {
                return null;
            }
            $size = self::uint32($bytes, $at + 4);
            $chunk = 8 + $size + ( $size & 1 );
            if ($type !== 'EXIF' && $type !== 'XMP ') {
                $kept .= substr($bytes, $at, $chunk);
            }
            $at += $chunk;
        }

        if ($at !== $length) {
            return null;
        }

        // VP8X comes first; its flags byte drops the EXIF (0x08) and XMP (0x04) bits.
        $kept[8] = chr(ord($kept[8]) & ~0x0C);

        return 'RIFF' . pack('V', strlen($kept) + 4) . 'WEBP' . $kept;
    }

    private static function uint32(string $bytes, int $at): int
    {
        return (int) ( unpack('V', $bytes, $at)[1] ?? 0 );
    }
}
