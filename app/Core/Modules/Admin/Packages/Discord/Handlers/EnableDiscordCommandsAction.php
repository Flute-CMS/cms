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

/**
 * Step 4: asks Discord whether it posts commands here and registers them. Stays open until the address is saved in the Developer Portal.
 */
final class EnableDiscordCommandsAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        session()->close();
        DiscordChecks::run();

        if (!DiscordState::has('endpoint_ok')) {
            $other = DiscordChecks::find('endpoint_other');

            return ActionResult::make()->validationErrors([
                '_form' => $other !== null
                    ? __('admin-discord.commands.other', [':address' => DiscordChecks::detail($other)])
                    : __('admin-discord.commands.not_set'),
            ]);
        }

        $settings = DiscordApi::settings();

        try {
            app(DiscordCommandSync::class)->sync(
                DiscordApi::configured(),
                $settings['application_id'],
                $settings['guild_id'],
            );
        } catch (DiscordApiException $e) {
            return ActionResult::make()->validationErrors(['_form' => DiscordChecks::message($e)]);
        }

        DiscordChecks::run();

        return ActionResult::make()->location(DiscordState::stepUrl('done'));
    }
}
