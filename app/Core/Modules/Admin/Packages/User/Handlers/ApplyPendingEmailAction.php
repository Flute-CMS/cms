<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Handlers;

use Flute\Admin\Packages\User\Support\UserAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;

final class ApplyPendingEmailAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $user = $id > 0 ? User::findByPK($id) : null;

        if ($user === null) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        if (empty($user->pendingEmail)) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        $user->email = $user->pendingEmail;
        $user->pendingEmail = null;
        $user->verified = true;
        $user->save();
        auth()->revokeVerificationTokens($user);

        ( new UserAuditRecorder() )->updated($user);

        return ActionResult::make()
            ->toast(__('admin-users.messages.pending_email_applied'), 'success')
            ->event('flute:surface.refresh')
            ->reload('users-table')
            ->withDedicatedAudit();
    }
}
