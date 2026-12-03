<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Handlers;

use Flute\Admin\Packages\Players\Support\MergeGuard;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerMerge;
use Flute\Core\Players\PlayerMergeService;
use Throwable;

/**
 * Undo one merge from the card's merge log and land on the restored profile.
 */
final class UnmergePlayerAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $mergeId = (int) $ctx->input('id');
        $record = $mergeId > 0 ? PlayerMerge::findByPK($mergeId) : null;

        if (!$record instanceof PlayerMerge) {
            return ActionResult::make()->toast(__('admin-players.merge.errors.not_found'), 'error');
        }

        $winner = Player::findByPK($record->winnerId);
        if ($winner instanceof Player && !MergeGuard::allows($winner)) {
            return ActionResult::make()->toast(__('admin-players.merge.errors.forbidden'), 'error');
        }

        try {
            $restored = app(PlayerMergeService::class)->unmerge($record, user()->getCurrentUser());
        } catch (Throwable $e) {
            logs('admin')->error('Player unmerge failed: ' . $e->getMessage(), ['exception' => $e]);

            // The reason is only in the log file, so the toast links straight to it.
            return ActionResult::make()->toastWithAction(
                __('admin-players.merge.errors.failed'),
                __('def.details'),
                (string) url('/admin/logs'),
                'error',
            );
        }

        return ActionResult::make()
            ->toast(__('admin-players.merge.unmerged'), 'success')
            ->location((string) url(route('admin.players.show', ['player' => $restored->id])));
    }
}
