<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Services;

use Exception;
use Flute\Core\Servers\RankPack;
use Flute\Core\Support\IconPacks;
use Flute\Core\Support\IconPacks\IconPackException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class RankPackUploader
{
    public function __construct(
        private readonly IconPacks $packs,
    ) {
    }

    /**
     * Upload and extract a custom rank pack from a ZIP archive. An SVG is stored
     * only as what the sanitizer leaves of it; `pack.json` only when it validates.
     *
     * @return array{pack: string, done: int, skipped: int, manifest: 'ok'|'none'|'invalid'}
     */
    public function upload(UploadedFile $file): array
    {
        try {
            return $this->packs->store(RankPack::kind(), $file)->toArray();
        } catch (IconPackException $e) {
            throw new Exception(
                __(
                    $e->reason === IconPackException::INVALID_ARCHIVE
                        ? 'admin-server.ranks_upload.invalid_archive'
                        : 'admin-server.ranks_upload.no_images',
                ),
                previous: $e,
            );
        }
    }

    public static function sanitizeName(?string $name): ?string
    {
        return IconPacks::sanitizeName($name);
    }
}
