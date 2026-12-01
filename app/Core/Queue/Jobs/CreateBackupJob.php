<?php

declare(strict_types = 1);

namespace Flute\Core\Queue\Jobs;

use Flute\Admin\Packages\Backup\Services\BackupService;
use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Core\Queue\Contracts\JobInterface;

/**
 * Runs a backup creation off the request thread; the payload holds only strings, so it stays serialisable.
 */
final class CreateBackupJob implements JobInterface
{
    /** Seconds this job may legitimately run before its reservation counts as abandoned. */
    public const TIMEOUT = 3600;

    public function handle(array $payload): void
    {
        $target = (string) ( $payload['target'] ?? '' );
        $moduleKey = (string) ( $payload['moduleKey'] ?? '' );
        $themeKey = (string) ( $payload['themeKey'] ?? '' );

        if ($target === '') {
            return;
        }

        $service = app(BackupService::class);

        $filename = match ($target) {
            'module' => $service->backupModule($moduleKey),
            'theme' => $service->backupTheme($themeKey),
            'modules' => $service->backupAllModules(),
            'themes' => $service->backupAllThemes(),
            'full' => $service->backupFull(),
            default => $service->backupCms(),
        };

        ( new AdminAuditRecorder() )->record('admin.backup.created', 'backup', $filename, [
            'target' => $target,
            'module_key' => $moduleKey !== '' ? $moduleKey : null,
            'theme_key' => $themeKey !== '' ? $themeKey : null,
        ]);
    }
}
