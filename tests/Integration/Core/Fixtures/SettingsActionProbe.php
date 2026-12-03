<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

final class SettingsActionProbe
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        return ActionResult::make()->toast('rotated');
    }
}
