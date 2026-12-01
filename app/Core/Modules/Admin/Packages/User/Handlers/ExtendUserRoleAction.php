<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Handlers;

use DateInterval;
use Flute\Admin\Packages\Roles\Support\RoleRanks;
use Flute\Admin\Packages\User\Support\UserRoleAssigner;
use Flute\Admin\Packages\User\Surfaces\UserRolesPanel;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Services\GrantService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Renew a time-limited role by {@see UserRolesPanel::EXTEND_DAYS} from max(now, current expiry). */
final class ExtendUserRoleAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $user = $id > 0 ? User::findByPK($id) : null;
        $roleId = (int) $ctx->input('roleId');
        $role = $roleId > 0 ? Role::findByPK($roleId) : null;
        $assigner = new UserRoleAssigner();

        if ($user === null || $role === null) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        $by = new DateInterval('P' . UserRolesPanel::EXTEND_DAYS . 'D');
        try {
            RoleRanks::write(
                [$role, $user],
                static fn(): bool => (
                    user()->can('admin.roles')
                    && $assigner->canAssign($role)
                    && app(AdminAuthorization::class)->allowsRecord($user, 'users.edit', 'admin.users')
                ),
                static fn() => $assigner->change($user, static fn() => app(GrantService::class)->extendRole(
                    $user,
                    $role,
                    $by,
                )),
            );
        } catch (AccessDeniedHttpException) {
            return ActionResult::make()->toast(__('admin-users.roles.not_assignable'), 'error');
        }

        return ActionResult::make()
            ->toast(__('admin-users.roles.extended', ['name' => $role->name]), 'success')
            ->event('flute:surface.refresh')
            ->withDedicatedAudit();
    }
}
