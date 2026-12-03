<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Support;

use Flute\Admin\Packages\Backup\Services\BackupService;
use Flute\Admin\UI\PageContext;

/**
 * Resolves a backup row from the trusted request identity.
 *
 * Backups have no ORM id: the row id is the filename, so flags like is_directory come from the live server listing, never the wire.
 */
final class BackupLocator
{
    public static function filename(PageContext $ctx): string
    {
        return trim((string) $ctx->input('id', ''));
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $filename, ?BackupService $service = null): ?array
    {
        if ($filename === '') {
            return null;
        }

        $service ??= app(BackupService::class);

        foreach ($service->getBackups() as $backup) {
            if ((string) ( $backup['filename'] ?? '' ) === $filename) {
                return $backup;
            }
        }

        return null;
    }
}
