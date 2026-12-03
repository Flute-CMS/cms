<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Handlers;

use Flute\Admin\Packages\User\Support\UserAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;

/**
 * Marks the email verified without sending a mail; per-record authorization runs upstream.
 */
final class VerifyUserEmailAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $user = $id > 0 ? User::findByPK($id) : null;

        if ($user === null) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        $user->verified = true;
        $user->save();

        ( new UserAuditRecorder() )->updated($user);

        return ActionResult::make()
            ->toast(__('admin-users.messages.email_verified'), 'success')
            ->event('flute:surface.refresh')
            ->reload('users-table')
            ->withDedicatedAudit();
    }
}
