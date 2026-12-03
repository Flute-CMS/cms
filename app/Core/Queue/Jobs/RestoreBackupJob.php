<?php

declare(strict_types = 1);

namespace Flute\Core\Queue\Jobs;

use Flute\Admin\Packages\Backup\Services\BackupService;
use Flute\Core\Queue\Contracts\JobInterface;

/**
 * Runs a backup restore off the request thread.
 *
 * Restore overwrites live files, so the job runs queued; is_directory is never trusted from the wire.
 */
final class RestoreBackupJob implements JobInterface
{
    /** Seconds this job may legitimately run before its reservation counts as abandoned. */
    public const TIMEOUT = 900;

    public function handle(array $payload): void
    {
        $filename = (string) ( $payload['filename'] ?? '' );

        if ($filename === '') {
            return;
        }

        $isDirectory = (bool) ( $payload['is_directory'] ?? false );

        app(BackupService::class)->restoreBackup($filename, $isDirectory);
    }
}
