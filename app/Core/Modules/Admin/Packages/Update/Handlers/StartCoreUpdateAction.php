<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Handlers;

use Flute\Admin\Packages\Update\Pages\UpdateCenterPage;
use Flute\Admin\Packages\Update\Support\CoreUpdate;
use Flute\Admin\Packages\Update\Support\UpdateAuditor;
use Flute\Admin\Packages\Update\Support\UpdateProgress;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Update\Exceptions\UpdateInProgressException;
use Flute\Core\Update\Runner\IssueSeverity;

final class StartCoreUpdateAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        if (UpdateProgress::active()) {
            return ActionResult::make()->toast(__('admin-update.update_in_progress'), 'error');
        }

        $core = new CoreUpdate();
        $release = $core->release();
        if ($release === null) {
            return ActionResult::make()->toast(__('admin-update.no_updates'), 'error');
        }

        $skipDump = (string) $ctx->input('skip_dump') === '1';
        $issues = $core->preflight($release, $skipDump);
        if (!$skipDump) {
            $core->keepChecks($release, $issues);
        }
        foreach ($issues as $issue) {
            if ($issue->severity === IssueSeverity::Blocking) {
                return ActionResult::make()
                    ->toast(CoreUpdate::describe($issue)['text'], 'error')
                    ->reload(UpdateCenterPage::PANEL);
            }
        }

        try {
            $started = $core->starter()->start(
                $release,
                fromCli: false,
                skipDump: $skipDump,
                actorId: (int) user()->id,
            );
        } catch (UpdateInProgressException) {
            return ActionResult::make()->toast(__('admin-update.update_in_progress'), 'error');
        }

        $core->remember($started['token']);
        ( new UpdateAuditor() )->requested('cms', null, ['version' => $release->version]);

        return ActionResult::make()->reload(UpdateCenterPage::PANEL)->withDedicatedAudit();
    }
}
