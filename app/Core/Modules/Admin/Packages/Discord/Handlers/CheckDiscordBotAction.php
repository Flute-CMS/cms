<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Discord\Handlers;

use Flute\Admin\Packages\Discord\Support\DiscordChecks;
use Flute\Admin\Packages\Discord\Support\DiscordState;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

final class CheckDiscordBotAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        session()->close();
        $failed = array_filter(DiscordChecks::run(), static fn(array $row): bool => $row['status'] === 'fail');

        return ActionResult::make()
            ->location(DiscordState::stepUrl(DiscordState::reached()))
            ->toast(
                __('admin-discord.checks.' . ( $failed === [] ? 'done' : 'found' )),
                $failed === [] ? 'success' : 'error',
            );
    }
}
