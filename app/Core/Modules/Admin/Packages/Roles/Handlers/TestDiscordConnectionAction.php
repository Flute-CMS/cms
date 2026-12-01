<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Handlers;

use Flute\Admin\Packages\Roles\Support\DiscordPanelRenderer;
use Flute\Admin\Packages\Roles\Support\DiscordProbe;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

/**
 * Read-only against the Discord API; the guild role list refreshes the mapping editor.
 */
final class TestDiscordConnectionAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $probe = ( new DiscordProbe() )->probe();

        return ActionResult::make()
            ->replace('#discord-panel', DiscordPanelRenderer::render($probe))
            ->toast(
                __($probe['ok'] ? 'admin-roles.discord.test_ok' : 'admin-roles.discord.test_failed'),
                $probe['ok'] ? 'success' : 'error',
            );
    }
}
