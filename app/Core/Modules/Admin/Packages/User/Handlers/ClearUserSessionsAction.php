<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Handlers;

use Flute\Admin\Packages\User\Services\AdminUsersService;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;

/**
 * Revokes every remember-token / device session; per-record authorization runs upstream.
 */
final class ClearUserSessionsAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $user = $id > 0 ? User::findByPK($id) : null;

        if ($user === null) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        if (user()->getCurrentUser()?->id === $user->id) {
            return ActionResult::make()->toast(__('admin-users.messages.cant_self_clear_sessions'), 'error');
        }

        app(AdminUsersService::class)->clearUserSessions($user);

        return ActionResult::make()
            ->toast(__('admin-users.messages.sessions_cleared'), 'success')
            ->event('flute:surface.refresh')
            ->reload('user-sessions-card')
            ->withDedicatedAudit();
    }
}
