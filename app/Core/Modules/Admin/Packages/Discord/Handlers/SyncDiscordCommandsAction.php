<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Discord\Handlers;

use Flute\Admin\Packages\Discord\Support\DiscordChecks;
use Flute\Admin\Packages\Discord\Support\DiscordState;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Bots\Discord\DiscordApi;
use Flute\Core\Bots\Discord\DiscordApiException;
use Flute\Core\Bots\Discord\DiscordCommandSync;

final class SyncDiscordCommandsAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $settings = DiscordApi::settings();
        if ($settings['application_id'] === '') {
            return ActionResult::make()->toast(__('admin-discord.checks.app_missing'), 'error');
        }

        session()->close();

        try {
            $count = app(DiscordCommandSync::class)->sync(
                DiscordApi::configured(),
                $settings['application_id'],
                $settings['guild_id'],
            );
        } catch (DiscordApiException $e) {
            return ActionResult::make()->toast(DiscordChecks::message($e), 'error');
        }

        DiscordChecks::run();

        return ActionResult::make()
            ->location(DiscordState::stepUrl('done'))
            ->toast(__('admin-discord.commands.synced', [':count' => $count]), 'success');
    }
}
