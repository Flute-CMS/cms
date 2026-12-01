<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Handlers;

use Flute\Admin\Packages\User\Services\AdminUsersService;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;

/**
 * Lifts all active blocks; per-record authorization runs upstream.
 */
final class UnblockUserAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $user = $id > 0 ? User::findByPK($id) : null;

        if ($user === null) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        app(AdminUsersService::class)->unblockUser($user);

        return ActionResult::make()
            ->toast(__('admin-users.messages.unblock_success'), 'success')
            ->event('flute:surface.refresh')
            ->reload('user-block-card')
            ->reload('users-table')
            ->withDedicatedAudit();
    }
}
