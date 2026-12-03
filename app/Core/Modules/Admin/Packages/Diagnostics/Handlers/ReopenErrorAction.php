<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Diagnostics\Handlers;

use Flute\Admin\Packages\Diagnostics\Support\CrashLocator;
use Flute\Admin\Packages\Diagnostics\Support\CrashTriage;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Throwable;

/**
 * Puts a resolved crash group back on the triage list.
 */
final class ReopenErrorAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $group = CrashLocator::group($ctx);

        if ($group === null) {
            return ActionResult::make()->toast(__('admin-diagnostics.messages.not_found'), 'error');
        }

        if ($group->resolvedAt === null) {
            return CrashTriage::refresh(__('admin-diagnostics.messages.already_open'), 'info');
        }

        try {
            $group->resolvedAt = null;
            $group->save();
        } catch (Throwable $e) {
            logs()->warning('Crash group reopen failed: ' . $e->getMessage(), ['exception' => $e]);

            return ActionResult::make()->toast(__('def.internal_server_error'), 'error');
        }

        return CrashTriage::refresh(__('admin-diagnostics.messages.reopened'));
    }
}
