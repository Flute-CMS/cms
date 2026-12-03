<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Handlers;

use Flute\Admin\Packages\User\Support\UserAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Flute\Core\Events\UserDeletingEvent;

/**
 * Deletes a single user; per-record authorization runs upstream (descriptor guard).
 */
final class DeleteUserAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $user = $id > 0 ? User::findByPK($id) : null;

        if ($user === null) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        if (user()->getCurrentUser()?->id === $user->id) {
            return ActionResult::make()->toast(__('admin-users.messages.cant_self_delete'), 'error');
        }

        events()->dispatch(new UserDeletingEvent($user), UserDeletingEvent::NAME);
        ( new UserAuditRecorder() )->deleted($user);

        // Soft delete keeps the row, so its sessions and tokens would otherwise stay valid.
        auth()->revokeSignIns($user);
        $user->delete();

        return ActionResult::make()
            ->toast(__('admin-users.messages.delete_success'), 'success')
            ->location((string) url('/admin/players'))
            ->withDedicatedAudit();
    }
}
