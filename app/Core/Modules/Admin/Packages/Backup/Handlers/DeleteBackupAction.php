<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Handlers;

use Flute\Admin\Packages\Backup\Services\BackupService;
use Flute\Admin\Packages\Backup\Support\BackupLocator;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Throwable;

/**
 * Identity is the filename from the trusted row id (backups have no ORM id); is_directory comes from the server listing.
 */
final class DeleteBackupAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $filename = BackupLocator::filename($ctx);
        $service = app(BackupService::class);
        $backup = BackupLocator::find($filename, $service);

        if ($backup === null) {
            return ActionResult::make()->toast(__('admin-backup.errors.backup_not_found'), 'error');
        }

        try {
            $service->deleteBackup($filename, (bool) $backup['is_directory']);
        } catch (Throwable $e) {
            logs('backup')->warning('Backup delete failed: ' . $e->getMessage(), ['exception' => $e]);

            return ActionResult::make()->toast(__('admin-backup.messages.delete_error', [
                'message' => __('def.internal_server_error'),
            ]), 'error');
        }

        return ActionResult::make()
            ->toast(__('admin-backup.messages.backup_deleted'), 'success')
            ->reload('backups-table')
            ->withDedicatedAudit();
    }
}
