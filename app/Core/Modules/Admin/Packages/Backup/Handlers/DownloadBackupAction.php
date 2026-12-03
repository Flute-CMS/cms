<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Handlers;

use Flute\Admin\Packages\Backup\Services\BackupService;
use Flute\Admin\Packages\Backup\Support\BackupLocator;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Throwable;

/**
 * A file stream cannot ride the JSON action wire, so this validates the target and redirects to the GET stream route (ZIP only).
 */
final class DownloadBackupAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $filename = BackupLocator::filename($ctx);
        $backup = BackupLocator::find($filename);

        if ($backup === null || (bool) $backup['is_directory'] === true) {
            return ActionResult::make()->toast(__('admin-backup.errors.backup_not_found'), 'error');
        }

        try {
            // Validates existence + traversal-safety + .zip extension; throws when invalid.
            app(BackupService::class)->getBackupPath($filename);
        } catch (Throwable) {
            return ActionResult::make()->toast(__('admin-backup.errors.backup_not_found'), 'error');
        }

        return ActionResult::make()->redirect(url('/admin/backup/download?filename=' . urlencode($filename))->get());
    }
}
