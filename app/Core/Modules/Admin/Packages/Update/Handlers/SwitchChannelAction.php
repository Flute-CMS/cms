<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Handlers;

use Flute\Admin\Packages\Update\Pages\UpdateCenterPage;
use Flute\Admin\Packages\Update\Support\UpdateAuditor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

/**
 * Toggles the update channel (stable <-> early) and re-checks; an explicit `channel` input wins over flipping.
 */
final class SwitchChannelAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $requested = (string) $ctx->input('channel', '');
        $previous = config('app.update_channel', 'stable');

        if (in_array($requested, ['stable', 'early'], true)) {
            $channel = $requested;
        } else {
            $current = config('app.update_channel', 'stable');
            $channel = $current === 'stable' ? 'early' : 'stable';
        }

        $appConfig = config('app');
        $appConfig['update_channel'] = $channel;
        config()->set('app', $appConfig);
        config()->save();

        ( new UpdateAuditor() )->channelSwitched((string) $previous, $channel);

        $label = $channel === 'early' ? __('admin-update.channel_early') : __('admin-update.channel_stable');

        return ActionResult::make()
            ->toast(__('admin-update.active_channel') . ': ' . $label, 'success')
            ->reload(UpdateCenterPage::PANEL)
            ->withDedicatedAudit();
    }
}
