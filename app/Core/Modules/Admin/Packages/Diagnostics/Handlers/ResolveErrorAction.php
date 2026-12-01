<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Diagnostics\Handlers;

use DateTimeImmutable;
use Flute\Admin\Packages\Diagnostics\Support\CrashLocator;
use Flute\Admin\Packages\Diagnostics\Support\CrashTriage;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Throwable;

/**
 * Marks one crash group as handled, keyed by the fingerprint from the trusted row id.
 */
final class ResolveErrorAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $group = CrashLocator::group($ctx);

        if ($group === null) {
            return ActionResult::make()->toast(__('admin-diagnostics.messages.not_found'), 'error');
        }

        if ($group->resolvedAt !== null) {
            return CrashTriage::refresh(__('admin-diagnostics.messages.already_resolved'), 'info');
        }

        try {
            $group->resolvedAt = new DateTimeImmutable();
            $group->save();
        } catch (Throwable $e) {
            logs()->warning('Crash group resolve failed: ' . $e->getMessage(), ['exception' => $e]);

            return ActionResult::make()->toast(__('def.internal_server_error'), 'error');
        }

        return CrashTriage::refresh(__('admin-diagnostics.messages.resolved'));
    }
}
