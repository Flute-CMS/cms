<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Handlers;

use Flute\Admin\Packages\Update\Pages\UpdateCenterPage;
use Flute\Admin\Packages\Update\Support\CoreUpdate;
use Flute\Admin\Packages\Update\Support\UpdateProgress;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

/** "Готово" on a finished (or failed) update: drop the result so the page shows the inventory again. */
final class DismissUpdateResultAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        if (!UpdateProgress::active()) {
            UpdateProgress::clear();
        }
        ( new CoreUpdate() )->dismiss();

        return ActionResult::make()->reload(UpdateCenterPage::PANEL)->withDedicatedAudit();
    }
}
