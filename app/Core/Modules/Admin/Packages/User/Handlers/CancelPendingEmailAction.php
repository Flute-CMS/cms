<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Handlers;

use Flute\Admin\Packages\User\Support\UserAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;

final class CancelPendingEmailAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $user = $id > 0 ? User::findByPK($id) : null;

        if ($user === null) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        $user->pendingEmail = null;
        $user->save();
        // With no pending change left, the link mailed to the dropped address would pass as a sign-up confirmation and sign its holder in.
        auth()->revokeVerificationTokens($user);

        ( new UserAuditRecorder() )->updated($user);

        return ActionResult::make()
            ->toast(__('admin-users.messages.pending_email_cancelled'), 'success')
            ->event('flute:surface.refresh')
            ->withDedicatedAudit();
    }
}
