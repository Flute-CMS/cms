<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Handlers;

use Flute\Admin\Packages\Update\Pages\UpdateCenterPage;
use Flute\Admin\Packages\Update\Support\CoreUpdate;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

final class CheckCoreUpdateAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        ( new CoreUpdate() )->forgetChecks();

        return ActionResult::make()->reload(UpdateCenterPage::PANEL);
    }
}
