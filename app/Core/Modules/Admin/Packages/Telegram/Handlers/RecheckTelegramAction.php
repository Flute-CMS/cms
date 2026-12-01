<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Telegram\Handlers;

use Flute\Admin\Packages\Telegram\Support\TelegramChecks;
use Flute\Admin\Packages\Telegram\Support\TelegramState;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

final class RecheckTelegramAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        if (!TelegramState::connected()) {
            return ActionResult::make()->location(TelegramState::stepUrl('bot'));
        }

        session()->close();
        TelegramChecks::run();

        return ActionResult::make()->location(TelegramState::stepUrl('setup'));
    }
}
