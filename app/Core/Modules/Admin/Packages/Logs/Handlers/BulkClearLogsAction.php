<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Handlers;

use Flute\Admin\Packages\Logs\Services\LogViewerService;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Throwable;

/**
 * Truncates each selected log file. Non-aborting: one bad or missing file never fails the batch.
 */
final class BulkClearLogsAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $files = $ctx->input('selected', []);
        if (!is_array($files) || $files === []) {
            return ActionResult::make()->toast(__('admin-logs.no_log_selected'), 'info');
        }

        $service = app(LogViewerService::class);
        $auditor = new ContentAuditRecorder();
        $done = 0;
        $skipped = 0;

        foreach ($files as $raw) {
            $file = (string) $raw;
            if ($file === '') {
                $skipped++;
                continue;
            }

            try {
                if ($service->clearLog($file)) {
                    $auditor->logCleared($file);
                    $done++;
                } else {
                    $skipped++;
                }
            } catch (Throwable) {
                $skipped++;
            }
        }

        $message = sprintf('%s: %d (%d)', __('admin-logs.cleared_success'), $done, $skipped);

        return ActionResult::make()
            ->toast($message, $done > 0 ? 'success' : 'info')
            ->reload('logs-table')
            ->withDedicatedAudit();
    }
}
