<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Handlers;

use Flute\Admin\Packages\Update\Pages\UpdateCenterPage;
use Flute\Admin\Packages\Update\Support\CoreUpdate;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Update\Exceptions\UpdateInProgressException;

final class CancelCoreUpdateAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        try {
            (new CoreUpdate())->starter()->cancel();
        } catch (UpdateInProgressException) {
            return ActionResult::make()->toast(__('admin-update.core.cancel_late'), 'error');
        }

        return ActionResult::make()->toast(__('admin-update.core.cancelled'))->reload(UpdateCenterPage::PANEL);
    }
}
