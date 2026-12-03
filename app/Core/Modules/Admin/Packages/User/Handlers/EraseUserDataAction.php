<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Flute\Core\Privacy\PrivacyService;

/**
 * GDPR erasure, irreversible; refuses protected accounts (admin.boss) instead of pretending it was queued.
 */
final class EraseUserDataAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $user = $id > 0 ? User::findByPK($id) : null;

        if ($user === null) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        if (user()->getCurrentUser()?->id === $user->id) {
            return ActionResult::make()->toast(__('admin-users.messages.cant_self_erase'), 'error');
        }

        $enqueued = app(PrivacyService::class)->requestErase($user);
        if ($enqueued) {
            // The erasure runs later from the queue; the account stops acting now.
            auth()->revokeSignIns($user);
        }

        return ActionResult::make()
            ->toast(
                $enqueued
                    ? __('admin-users.messages.gdpr_erase_queued')
                    : __('admin-users.messages.gdpr_erase_refused'),
                $enqueued ? 'success' : 'error',
            )
            ->withDedicatedAudit();
    }
}
