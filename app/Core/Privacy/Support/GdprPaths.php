<?php

declare(strict_types = 1);

namespace Flute\Core\Privacy\Support;

/**
 * GDPR export files on local storage; the filename embeds the user id and a one-time token, so it is unguessable.
 */
final class GdprPaths
{
    public const EXPORT_SUBDIR = 'app/gdpr-exports';

    public static function exportDir(): string
    {
        if (function_exists('storage_path')) {
            return rtrim(storage_path(self::EXPORT_SUBDIR), '/\\');
        }

        return rtrim(sys_get_temp_dir(), '/\\') . '/' . self::EXPORT_SUBDIR;
    }

    public static function exportFile(int $userId, #[\SensitiveParameter] string $token): string
    {
        $safeToken = preg_replace('/[^a-zA-Z0-9]/', '', $token) ?: 'export';

        return self::exportDir() . '/' . $userId . '-' . $safeToken . '.json';
    }

    /**
     * Touched when a user requests their own export; its mtime is the rate-limit clock.
     */
    public static function requestStamp(int $userId): string
    {
        return self::exportDir() . '/.requested-' . $userId;
    }

    /** Every export archive of the user and their request stamp. */
    public static function deleteExports(int $userId): void
    {
        foreach (glob(self::exportDir() . '/' . $userId . '-*.json') ?: [] as $file) {
            @unlink($file);
        }

        @unlink(self::requestStamp($userId));
    }

    public static function ensureExportDir(): void
    {
        $dir = self::exportDir();

        if (!is_dir($dir)) {
            @mkdir($dir, 0o750, true);
        }
    }
}
