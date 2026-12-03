<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Handlers;

use Flute\Admin\Packages\Translations\Pages\LanguagesPage;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

final class OpenLanguages
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        return ActionResult::make()->location((string) url(LanguagesPage::URL));
    }
}
