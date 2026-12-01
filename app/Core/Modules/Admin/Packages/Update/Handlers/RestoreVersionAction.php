<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Handlers;

use Flute\Admin\Packages\Update\Support\CoreUpdate;
use Flute\Admin\Packages\Update\Support\UpdateAuditor;
use Flute\Admin\Packages\Update\Support\UpdateProgress;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Update\Exceptions\RestoreUnavailableException;
use Flute\Core\Update\Exceptions\UpdateInProgressException;
use Flute\Core\Update\Runner\IssueSeverity;

/** The site goes into maintenance at once, so the page follows the restore through public/update.php. */
final class RestoreVersionAction
{
    public const EVENT = 'flute:update.runner';

    public function __invoke(PageContext $ctx): ActionResult
    {
        if (UpdateProgress::active()) {
            return ActionResult::make()->toast(__('admin-update.update_in_progress'), 'error');
        }

        $core = new CoreUpdate();
        $version = (string) $ctx->input('version');
        foreach ($core->restorePreflight($version) as $issue) {
            if ($issue->severity === IssueSeverity::Blocking) {
                return ActionResult::make()->toast(CoreUpdate::describe($issue)['text'], 'error');
            }
        }

        try {
            $started = $core->starter()->restore($version, fromCli: false, actorId: (int) user()->id);
        } catch (RestoreUnavailableException) {
            return ActionResult::make()->toast(__('admin-update.core.restore_gone', ['version' => $version]), 'error');
        } catch (UpdateInProgressException) {
            return ActionResult::make()->toast(__('admin-update.update_in_progress'), 'error');
        }

        $core->remember($started['token']);
        ( new UpdateAuditor() )->requested('cms', null, ['version' => $version, 'restore' => true]);

        return ActionResult::make()
            ->event(self::EVENT, ['token' => $started['token'], 'endpoint' => (string) url('/update.php')])
            ->withDedicatedAudit();
    }
}
