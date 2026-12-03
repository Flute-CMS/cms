<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Diagnostics\Handlers;

use Flute\Admin\Packages\Diagnostics\Pages\SchedulerPage;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Scheduler\TaskScheduler;

/** "Run now" on one scheduled task. The name is looked up in the registry, never called from input. */
final class RunTaskAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $tasks = app(TaskScheduler::class);
        $task = $tasks->get((string) $ctx->input('id'));

        if ($task === null) {
            return ActionResult::make()->toast(__('admin-diagnostics.scheduler.not_found'), 'error');
        }

        $status = $tasks->run($task);

        return ActionResult::make()
            ->toast(__('admin-diagnostics.scheduler.result.' . $status, ['name' => __($task->displayLabel())]), match (
                $status
            ) {
                TaskScheduler::STATUS_OK => 'success',
                TaskScheduler::STATUS_FAILED => 'error',
                default => 'info',
            })
            ->reload(SchedulerPage::TABLE);
    }
}
