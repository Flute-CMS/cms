<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Handlers;

use Flute\Admin\Packages\Players\Pages\PlayerCardPage;
use Flute\Admin\Packages\Players\Support\MergeGuard;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Players\Exceptions\UnlinkRefused;
use Flute\Core\Players\PlayerAccountLinker;
use Flute\Core\Players\PlayerService;

/**
 * Take a game identity off the site account the player belongs to; the same rules as the owner's own unlink.
 */
final class UnlinkIdentityAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $identity = PlayerIdentity::findByPK((int) $ctx->input('id'));
        $user = $identity instanceof PlayerIdentity ? PlayerService::linkedUser($identity->player) : null;
        if (!$identity instanceof PlayerIdentity || $user === null) {
            return ActionResult::make()->toast(__('gamelink.profile.unlink_errors.not_linked'), 'error');
        }

        if (!MergeGuard::allows($identity->player)) {
            return ActionResult::make()->toast(__('admin-players.merge.errors.forbidden'), 'error');
        }

        try {
            app(PlayerAccountLinker::class)->unlink($user, $identity->id, user()->getCurrentUser());
        } catch (UnlinkRefused $e) {
            return ActionResult::make()->toast(__('admin-players.unlink.errors.' . $e->getMessage()), 'error');
        }

        return ActionResult::make()
            ->toast(__('admin-players.unlink.done'), 'success')
            ->reload(PlayerCardPage::BODY)
            ->withDedicatedAudit();
    }
}
