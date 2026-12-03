<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Handlers;

use Flute\Admin\Packages\Roles\Support\RoleWriter;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

/**
 * Flip the global Discord role-sync gate (`app.discord_link_roles`).
 */
final class ToggleDiscordSyncAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $enabled = filter_var($ctx->input('discord_link_roles'), FILTER_VALIDATE_BOOLEAN);

        ( new RoleWriter() )->setDiscordSyncEnabled($enabled);

        return ActionResult::make()
            ->toast(__('admin-roles.discord_sync.saved'), 'success')
            ->markClean('discord-sync')
            ->location((string) url('/admin/roles?view=discord'));
    }
}
