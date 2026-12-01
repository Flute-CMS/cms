<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Stickers;

use Flute\Core\Database\Entities\Sticker;
use Flute\Core\Discussion\Exceptions\StickerRejected;
use Flute\Core\Support\FileUploader;
use Flute\Core\Support\Media\AnimatedImages;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;

/**
 * A sticker's files as the site keeps them: pictures cleaned by the uploader (animated ones with their frames),
 * a Lottie checked to carry no script or outside file, a WebM checked to be one.
 */
final class StickerFiles
{
    public const MAX_MB = 2;
    public const MAX_LOTTIE_BYTES = 2 * 1024 * 1024;
    public const MAX_VIDEO_BYTES = 1024 * 1024;

    private const MAX_DEPTH = 64;

    private const EXTENSIONS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private readonly FileUploader $uploader,
    ) {
    }

    /**
     * @return array{kind: string, file: string, still: ?string}
     * @throws StickerRejected
     */
    public function fromUpload(UploadedFile $file): array
    {
        try {
            $clean = $this->uploader->sanitizeAnimatedImage($file, self::MAX_MB);
        } catch (Throwable $e) {
            throw new StickerRejected($file->getSize() > ( self::MAX_MB * 1024 * 1024 ) ? 'size' : 'type', 0, $e);
        }
        $path = $this->put($clean['bytes'], self::EXTENSIONS[$clean['mime']] ?? 'webp');
        if (!$clean['animated']) {
            return ['kind' => Sticker::IMAGE, 'file' => $path, 'still' => null];
        }
        $first = $clean['mime'] === 'image/webp' ? AnimatedImages::firstWebpFrame($clean['bytes']) : $clean['bytes'];

        return ['kind' => Sticker::ANIMATED, 'file' => $path, 'still' => $this->still($first)];
    }

    /**
     * A picture that came as bytes (an import), taken like an upload.
     *
     * @return array{kind: string, file: string, still: ?string}
     * @throws StickerRejected
     */
    public function fromBytes(string $bytes, string $name): array
    {
        $temp = tempnam(sys_get_temp_dir(), 'flute-sticker');
        if ($temp === false || file_put_contents($temp, $bytes) === false) {
            throw new StickerRejected('broken');
        }

        try {
            return $this->fromUpload(new UploadedFile($temp, $name, null, null, true));
        } finally {
            @unlink($temp);
        }
    }

    /**
     * A Telegram `.tgs`: gzip of a Lottie JSON.
     *
     * @return array{kind: string, file: string, still: ?string}
     * @throws StickerRejected
     */
    public function fromLottie(string $gzipped, ?string $thumbnail): array
    {
        $json = self::lottie($gzipped);

        return ['kind' => Sticker::LOTTIE, 'file' => $this->put($json, 'json'), 'still' => $this->still($thumbnail)];
    }

    /**
     * @return array{kind: string, file: string, still: ?string}
     * @throws StickerRejected
     */
    public function fromVideo(string $webm, ?string $thumbnail): array
    {
        if (strlen($webm) > self::MAX_VIDEO_BYTES) {
            throw new StickerRejected('size');
        }
        if (!str_starts_with($webm, "\x1A\x45\xDF\xA3") || !str_contains(substr($webm, 0, 64), 'webm')) {
            throw new StickerRejected('video');
        }

        return ['kind' => Sticker::VIDEO, 'file' => $this->put($webm, 'webm'), 'still' => $this->still($thumbnail)];
    }

    public function remove(Sticker $sticker): void
    {
        $this->uploader->removeUploadedFile($sticker->file);
        $this->uploader->removeUploadedFile($sticker->still);
    }

    /**
     * The Lottie a `.tgs` holds, re-encoded, when it plays without expressions (`x`), outside or embedded files
     * (image assets) and within the size and depth limits.
     *
     * @throws StickerRejected
     */
    public static function lottie(string $gzipped): string
    {
        if (strlen($gzipped) > self::MAX_LOTTIE_BYTES) {
            throw new StickerRejected('size');
        }
        $json = @gzdecode($gzipped, self::MAX_LOTTIE_BYTES);
        if (!is_string($json)) {
            throw new StickerRejected('lottie');
        }
        $data = json_decode($json, true, self::MAX_DEPTH);
        if (
            !is_array($data)
            || !is_array($data['layers'] ?? null)
            || !is_numeric($data['w'] ?? null)
            || !is_numeric($data['h'] ?? null)
            || !self::playsSafely($data)
        ) {
            throw new StickerRejected('lottie');
        }

        return (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** @param array<mixed> $node */
    private static function playsSafely(array $node): bool
    {
        foreach ($node as $key => $value) {
            if ($key === 'x' && is_string($value)) {
                return false;
            }
            // An asset with a path or a file name is a picture the player would fetch or decode.
            if (( $key === 'u' || $key === 'p' ) && is_string($value)) {
                return false;
            }
            if (is_array($value) && !self::playsSafely($value)) {
                return false;
            }
        }

        return true;
    }

    /** The first frame as a WebP, re-encoded from its pixels; null when there is none or GD cannot read it. */
    private function still(?string $bytes): ?string
    {
        if ($bytes === null || $bytes === '' || !function_exists('imagecreatefromstring')) {
            return null;
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return null;
        }
        imagepalettetotruecolor($image);
        imagesavealpha($image, true);
        ob_start();
        $written = imagewebp($image, null, 85);
        $webp = (string) ob_get_clean();

        return $written && $webp !== '' ? $this->put($webp, 'webp') : null;
    }

    private function put(string $bytes, string $extension): string
    {
        return $this->uploader->putUpload(bin2hex(random_bytes(16)) . '.' . $extension, $bytes);
    }
}
