<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Handlers;

use DomainException;
use Flute\Admin\Packages\User\Services\AdminUsersService;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Throwable;

final class TerminateUserSessionAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $user = $id > 0 ? User::findByPK($id) : null;

        if ($user === null) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        $deviceId = (int) $ctx->input('deviceId');
        if ($deviceId <= 0) {
            return ActionResult::make()->toast(__('admin-users.messages.session_not_found'), 'error');
        }

        try {
            app(AdminUsersService::class)->terminateSession($user, $deviceId);
        } catch (Throwable $e) {
            logs()->warning($e);

            return ActionResult::make()->toast(
                $e instanceof DomainException ? $e->getMessage() : __('def.unknown_error'),
                'error',
            );
        }

        return ActionResult::make()
            ->toast(__('admin-users.messages.session_terminated'), 'success')
            ->event('flute:surface.refresh')
            ->reload('user-sessions-card')
            ->withDedicatedAudit();
    }
}
