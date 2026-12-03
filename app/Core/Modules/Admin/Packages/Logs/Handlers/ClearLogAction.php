<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Handlers;

use Flute\Admin\Packages\Logs\Services\LogViewerService;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Throwable;

/**
 * Truncates one log file. The name is sanitised by LogViewerService (basename, .log only) before any filesystem access.
 */
final class ClearLogAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $file = (string) $ctx->input('id', '');
        if ($file === '') {
            return ActionResult::make()->toast(__('admin-logs.no_log_selected'), 'error');
        }

        $service = app(LogViewerService::class);

        try {
            $ok = $service->clearLog($file);
        } catch (Throwable) {
            $ok = false;
        }

        if (!$ok) {
            return ActionResult::make()->toast(__('admin-logs.cleared_error'), 'error');
        }

        ( new ContentAuditRecorder() )->logCleared($file);

        return ActionResult::make()
            ->toast(__('admin-logs.cleared_success'), 'success')
            ->reload('logs-table')
            ->withDedicatedAudit();
    }
}
