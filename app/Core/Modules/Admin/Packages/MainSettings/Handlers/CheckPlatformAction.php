<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Platform\Services\PlatformSyncService;
use Throwable;

/**
 * Syncs with the platform now and writes the outcome and the round trip into the Flute row.
 */
final class CheckPlatformAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $started = hrtime(true);

        try {
            app(PlatformSyncService::class)->sync(force: true);
            $result = [
                'ok' => true,
                'text' => __('admin-main-settings.platform.check_ok', [
                    'ms' => (int) ( ( hrtime(true) - $started ) / 1_000_000 ),
                ]),
            ];
        } catch (Throwable $e) {
            logs('platform')->warning('Platform check failed: ' . $e->getMessage());
            $result = ['ok' => false, 'text' => __('admin-main-settings.platform.check_failed')];
        }

        return ActionResult::make()->replace(
            '#settings-flute-key',
            view('admin-main-settings::flute-key.settings-row', ['result' => $result])->render(),
        );
    }
}
