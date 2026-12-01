<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Handlers;

use Flute\Admin\Packages\Backup\Services\BackupService;
use Flute\Admin\Packages\Backup\Support\BackupLocator;
use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Queue\Jobs\RestoreBackupJob;
use Flute\Core\Queue\QueueService;
use Throwable;

/** Queues {@see RestoreBackupJob} for the given backup, or runs it in the request when no queue worker is alive. */
final class RestoreBackupAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $filename = BackupLocator::filename($ctx);
        $service = app(BackupService::class);
        $backup = BackupLocator::find($filename, $service);

        if ($backup === null) {
            return ActionResult::make()->toast(__('admin-backup.errors.backup_not_found'), 'error');
        }

        $payload = ['filename' => $filename, 'is_directory' => (bool) $backup['is_directory']];
        $queue = app(QueueService::class);
        // No worker drains the queue: a queued restore would never run, so it runs here.
        $inline = !$queue->workerAlive();

        try {
            if ($inline) {
                ( new RestoreBackupJob() )->handle($payload);
            } else {
                $queue->push(RestoreBackupJob::class, $payload);
            }
        } catch (Throwable $e) {
            logs('backup')->error('Backup restore enqueue failed: ' . $e->getMessage(), ['exception' => $e]);

            // The reason is only in the log file, so the toast links straight to it.
            return ActionResult::make()->toastWithAction(
                __('admin-backup.messages.restore_error', ['message' => __('def.internal_server_error')]),
                __('def.details'),
                (string) url('/admin/logs'),
                'error',
            );
        }

        ( new AdminAuditRecorder() )->record('admin.backup.restore_requested', 'backup', $filename, [
            'is_directory' => (bool) $backup['is_directory'],
        ]);

        return ActionResult::make()
            ->toast(
                __($inline ? 'admin-backup.messages.restore_success' : 'admin-backup.messages.restore_queued'),
                'success',
            )
            ->reload('backups-table')
            ->withDedicatedAudit();
    }
}
