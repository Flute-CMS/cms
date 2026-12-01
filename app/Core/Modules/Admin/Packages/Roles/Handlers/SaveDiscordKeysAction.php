<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Handlers;

use Flute\Admin\Packages\Roles\Support\DiscordPanelRenderer;
use Flute\Admin\Packages\Roles\Support\DiscordProbe;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

/**
 * Gated on `admin.socials`. A blank token keeps the stored one; a blank guild id clears it.
 */
final class SaveDiscordKeysAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $token = $ctx->input('discord_token');
        $guildId = $ctx->input('discord_guild_id');

        ( new DiscordProbe() )->saveKeys(
            is_scalar($token) ? (string) $token : null,
            is_scalar($guildId) ? (string) $guildId : null,
        );

        return ActionResult::make()
            ->replace('#discord-panel', DiscordPanelRenderer::render())
            ->markClean('discord-keys')
            ->toast(__('admin-roles.discord.keys_saved'), 'success');
    }
}
