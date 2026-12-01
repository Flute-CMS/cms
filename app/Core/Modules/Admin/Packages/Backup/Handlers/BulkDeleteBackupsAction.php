<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Handlers;

use Flute\Admin\Packages\Backup\Services\BackupService;
use Flute\Admin\Packages\Backup\Support\BackupTarget;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Throwable;

/**
 * Each filename is authorized per record (skip-and-continue); is_directory comes from the live listing, never the client.
 */
final class BulkDeleteBackupsAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $selected = $ctx->input('selected', []);
        if (!is_array($selected) || $selected === []) {
            return ActionResult::make()->toast(__('admin-backup.messages.nothing_selected'), 'info');
        }

        $service = app(BackupService::class);
        $auth = app(AdminAuthorization::class);

        // Recover the directory flag from the trusted server listing.
        $index = [];
        foreach ($service->getBackups() as $backup) {
            $index[(string) ( $backup['filename'] ?? '' )] = (bool) ( $backup['is_directory'] ?? false );
        }

        $done = 0;
        $skipped = 0;

        foreach ($selected as $raw) {
            $filename = is_string($raw) ? trim($raw) : '';
            if ($filename === '' || !array_key_exists($filename, $index)) {
                $skipped++;
                continue;
            }

            try {
                $auth->authorizeRecord(new BackupTarget('delete', $filename), 'backup.delete', 'admin.boss');
                $service->deleteBackup($filename, $index[$filename]);
                $done++;
            } catch (Throwable $e) {
                logs('backup')->warning("Bulk delete backup failed for {$filename}: " . $e->getMessage());
                $skipped++;
            }
        }

        $message = __('admin-backup.messages.bulk_deleted', ['done' => $done, 'skipped' => $skipped]);

        return ActionResult::make()
            ->toast($message, $done > 0 ? 'success' : 'info')
            ->reload('backups-table')
            ->withDedicatedAudit();
    }
}
