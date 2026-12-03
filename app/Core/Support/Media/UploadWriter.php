<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Media;

use Exception;
use Flute\Core\Modules\Studio\Decor\SvgSanitizer;
use Flute\Core\Support\FileUploader;
use Flute\Core\Support\MediaLibrary;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;

/** Checks one upload against the types a field takes and writes it to the library folder. */
final class UploadWriter
{
    public function __construct(
        private readonly FileUploader $uploader,
    ) {
    }

    /**
     * @param list<string> $accept extensions the caller takes ([] = any image)
     * @return string the stored path
     *
     * @mago-ignore analysis:non-existent-class-like,invalid-method-access,mixed-argument — Symfony is outside the analyser's view
     */
    public function write(UploadedFile $file, array $accept): string
    {
        if (!$file->isValid()) {
            throw new MediaException('media.errors.invalid');
        }

        $svg = ImageFile::isSvg($file);
        $ext = $svg ? 'svg' : strtolower((string) $file->guessExtension());

        if (!in_array($ext, MediaLibrary::IMAGE_EXTENSIONS, true)) {
            throw new MediaException('media.errors.invalid');
        }

        if (!self::takes($ext, $accept)) {
            $types = array_unique(array_map(strtoupper(...), array_map(self::family(...), self::accepted($accept))));

            throw new MediaException('media.errors.type', params: ['types' => implode(', ', $types)]);
        }

        if (!$svg) {
            try {
                return (string) $this->uploader->uploadImage($file, MediaLibrary::MAX_MB);
            } catch (Exception $e) {
                // FileUploader reports every refusal as a plain Exception; anything else is a bug and propagates.
                throw new MediaException(
                    str_contains($e->getMessage(), 'size') ? 'media.errors.too_large' : 'media.errors.invalid',
                );
            }
        }

        if ((int) $file->getSize() > MediaLibrary::SVG_MAX_BYTES) {
            throw new MediaException('media.errors.too_large');
        }

        $clean = SvgSanitizer::clean((string) file_get_contents($file->getPathname()));

        if ($clean === '') {
            throw new MediaException('media.errors.invalid');
        }

        try {
            return $this->uploader->putUpload(bin2hex(random_bytes(16)) . '.svg', $clean);
        } catch (Throwable) {
            throw new MediaException('media.errors.storage', [], 500);
        }
    }

    /** @param list<string> $accept */
    public static function takes(string $ext, array $accept): bool
    {
        return in_array(self::family($ext), array_map(self::family(...), self::accepted($accept)), true);
    }

    public static function family(string $ext): string
    {
        return $ext === 'jpeg' ? 'jpg' : $ext;
    }

    /**
     * @param list<string> $accept
     * @return list<string>
     */
    private static function accepted(array $accept): array
    {
        return $accept === []
            ? MediaLibrary::UPLOAD_EXTENSIONS
            : array_values(array_intersect($accept, MediaLibrary::UPLOAD_EXTENSIONS));
    }
}
