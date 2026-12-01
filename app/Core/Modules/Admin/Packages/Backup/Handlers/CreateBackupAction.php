<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Handlers;

use Flute\Admin\Packages\Backup\Support\BackupTarget;
use Flute\Admin\Packages\Backup\Surfaces\CreateBackupSurface;
use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Queue\Jobs\CreateBackupJob;
use Flute\Core\Queue\QueueService;
use Flute\Core\Scheduler\TaskScheduler;
use Throwable;

/** Validates input, enforces BackupTarget authorization, then enqueues {@see CreateBackupJob}. */
final class CreateBackupAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $target = trim((string) $ctx->input('target', ''));
        $moduleKey = trim((string) $ctx->input('moduleKey', ''));
        $themeKey = trim((string) $ctx->input('themeKey', ''));

        $auth = app(AdminAuthorization::class);

        try {
            $auth->authorizeRecord(new BackupTarget('create', $target), 'backup.create', 'admin.boss');
        } catch (Throwable) {
            return ActionResult::make()->toast(__('def.access_denied'), 'error');
        }

        $error = $this->validate($target, $moduleKey, $themeKey);
        if ($error !== []) {
            return ActionResult::make()->validationErrors($error);
        }

        $payload = ['target' => $target, 'moduleKey' => $moduleKey, 'themeKey' => $themeKey];

        // Seamless default: with no cron the queue never drains, so a queued
        // backup would wait forever. Then it runs right here instead.
        $inline = app(TaskScheduler::class)->isCronStale();

        try {
            if ($inline) {
                ( new CreateBackupJob() )->handle($payload);
            } else {
                app(QueueService::class)->push(CreateBackupJob::class, $payload);
            }
        } catch (Throwable $e) {
            logs('backup')->error('Backup create enqueue failed: ' . $e->getMessage(), ['exception' => $e]);

            // The reason is only in the log file, so the toast links straight to it.
            return ActionResult::make()->toastWithAction(
                __('admin-backup.messages.backup_error', ['message' => __('def.internal_server_error')]),
                __('def.details'),
                (string) url('/admin/logs'),
                'error',
            );
        }

        ( new AdminAuditRecorder() )->record('admin.backup.create_requested', 'backup', null, [
            'target' => $target,
            'module_key' => $moduleKey !== '' ? $moduleKey : null,
            'theme_key' => $themeKey !== '' ? $themeKey : null,
        ]);

        return ActionResult::make()
            ->toast(
                __($inline ? 'admin-backup.messages.backup_done' : 'admin-backup.messages.backup_queued'),
                'success',
            )
            ->closeSurface(CreateBackupSurface::ID)
            ->reload('backups-table')
            ->withDedicatedAudit();
    }

    /**
     * @return array<string, string>
     */
    private function validate(string $target, string $moduleKey, string $themeKey): array
    {
        if ($target === '') {
            return ['target' => __('validator.required')];
        }

        if ($target === 'module' && $moduleKey === '') {
            return ['moduleKey' => __('validator.required')];
        }

        if ($target === 'theme' && $themeKey === '') {
            return ['themeKey' => __('validator.required')];
        }

        return [];
    }
}
