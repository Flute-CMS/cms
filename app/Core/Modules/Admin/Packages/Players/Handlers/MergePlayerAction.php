<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Handlers;

use Flute\Admin\Packages\Players\Support\MergeGuard;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Players\PlayerMergeService;
use Throwable;

/**
 * Join another player into the one whose card is open; the transactional move, snapshot and audit live in PlayerMergeService.
 */
final class MergePlayerAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $winnerId = (int) $ctx->routeParam('player', 0);
        $loserId = (int) $ctx->input('id');

        $winner = $winnerId > 0 ? Player::findByPK($winnerId) : null;
        $loser = $loserId > 0 ? Player::findByPK($loserId) : null;

        if (!$winner instanceof Player || !$loser instanceof Player) {
            return ActionResult::make()->toast(__('admin-players.merge.errors.not_found'), 'error');
        }

        if ($winner->id === $loser->id) {
            return ActionResult::make()->toast(__('admin-players.merge.errors.same'), 'error');
        }

        if (!MergeGuard::allows($winner, $loser)) {
            return ActionResult::make()->toast(__('admin-players.merge.errors.forbidden'), 'error');
        }

        try {
            app(PlayerMergeService::class)->merge($winner, $loser, user()->getCurrentUser());
        } catch (Throwable $e) {
            logs('admin')->error('Player merge failed: ' . $e->getMessage(), ['exception' => $e]);

            // The reason is only in the log file, so the toast links straight to it.
            return ActionResult::make()->toastWithAction(
                __('admin-players.merge.errors.failed'),
                __('def.details'),
                (string) url('/admin/logs'),
                'error',
            );
        }

        return ActionResult::make()
            ->toast(__('admin-players.merge.merged'), 'success')
            ->location((string) url(route('admin.players.show', ['player' => $winner->id])));
    }
}
