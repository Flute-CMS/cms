<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Handlers;

use Flute\Admin\Packages\Roles\Support\DiscordPanelRenderer;
use Flute\Admin\Packages\Roles\Support\DiscordSyncRunner;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

/**
 * Pushes one batch of linked accounts' roles to Discord per call; the panel offers to continue.
 */
final class SyncDiscordRolesAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $report = ( new DiscordSyncRunner() )->run((int) $ctx->input('offset'));

        return ActionResult::make()
            ->replace('#discord-panel', DiscordPanelRenderer::render(null, $report))
            ->toast(
                __('admin-roles.discord.sync_report', [
                    'done' => $report['processed'],
                    'total' => $report['total'],
                    'ok' => $report['synced'],
                    'failed' => $report['failed'],
                ]),
                $report['failed'] > 0 ? 'warning' : 'success',
            );
    }
}
