<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Discord\Handlers;

use Flute\Admin\Packages\Discord\Support\DiscordChecks;
use Flute\Admin\Packages\Discord\Support\DiscordRoles;
use Flute\Admin\Packages\Discord\Support\DiscordState;
use Flute\Admin\Packages\Roles\Support\DiscordProbe;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

/** Step 3: the server the bot works on — commands appear there and its roles can be picked. */
final class SaveDiscordServerAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $guildId = trim((string) $ctx->input('guild_id', ''));
        if (!ctype_digit($guildId)) {
            return ActionResult::make()->validationErrors(['guild_id' => __('admin-discord.errors.guild_id')]);
        }

        ( new DiscordProbe() )->saveKeys(null, $guildId);
        DiscordRoles::forget($guildId);

        session()->close();
        DiscordChecks::run();

        $failed = DiscordChecks::find('guild_fail');
        if ($failed !== null) {
            return ActionResult::make()->validationErrors([
                'guild_id' => DiscordChecks::detail($failed) ?: __('admin-discord.checks.guild_fail'),
            ]);
        }

        return ActionResult::make()->location(DiscordState::stepUrl('commands'));
    }
}
