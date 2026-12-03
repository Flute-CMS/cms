<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Diagnostics\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Platform\Jobs\RefreshEncryptedModulesJob;
use Flute\Core\Queue\QueueService;
use Flute\Core\Update\Package\PackageRuntime;

final class RefreshPackagesAction
{
    private const LANG = 'admin-diagnostics.environment.ioncube.target.';

    public function __invoke(PageContext $ctx): ActionResult
    {
        @set_time_limit(900);
        ignore_user_abort(true);

        // This request runs on the site's own PHP: the only place a package can be fetched for another minor.
        $runtime = PackageRuntime::current();
        $result = app(RefreshEncryptedModulesJob::class)->refresh($runtime);

        if ($result['retry_after'] !== null) {
            app(QueueService::class)->push(
                RefreshEncryptedModulesJob::class,
                ['runtime' => $runtime->forQueue()],
                $result['retry_after'],
            );
        }

        [$text, $tone] = match (true) {
            $result['busy'] => [__(self::LANG . 'busy'), 'info'],
            $result['failed'] !== [] => [
                implode("\n", array_map(
                    static fn(string $module, string $reason): string => $module . ': ' . $reason,
                    array_keys($result['failed']),
                    $result['failed'],
                )),
                'error',
            ],
            $result['retry_after'] !== null => [
                __(self::LANG . 'preparing', [
                    'minutes' => max(1, (int) ceil($result['retry_after'] / 60)),
                ]),
                'info',
            ],
            $result['refreshed'] !== [] => [
                __(self::LANG . 'refreshed', [
                    'modules' => implode(', ', $result['refreshed']),
                ]),
                'success',
            ],
            default => [__(self::LANG . 'nothing'), 'info'],
        };

        $page = (string) url('/admin/diagnostics/environment');
        if ($result['refreshed'] === []) {
            return ActionResult::make()->toast($text, $tone)->location($page);
        }

        // The menu and the banner of switched-off modules live in the shell, so the whole page is loaded again.
        toast()->success($text)->push();

        return ActionResult::make()->redirect($page);
    }
}
