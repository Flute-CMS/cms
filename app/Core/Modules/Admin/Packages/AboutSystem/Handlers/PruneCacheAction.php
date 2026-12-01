<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AboutSystem\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Cache\CacheMaintenance;

final class PruneCacheAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        // 8s budget: keeps the button responsive; whatever is not finished this
        // pass is picked up by the daily post-response/cron maintenance.
        $stats = CacheMaintenance::run(8000);
        CacheMaintenance::stamp();

        try {
            cache()->delete('admin_about_system_storage_stats');
        } catch (\Throwable $e) {
            logs()->warning($e);
        }

        return ActionResult::make()
            ->toast(__('admin-about-system.storage.prune_success', [
                'files' => $stats['deleted_files'],
                'freed' => number_format($stats['freed_bytes'] / 1048576, 1),
            ]), 'success')
            ->location((string) url('/admin/about-system'));
    }
}
