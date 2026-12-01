<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Handlers;

use Flute\Admin\Packages\Roles\Support\RoleMembersRenderer;
use Flute\Admin\Packages\Roles\Support\RoleRanks;
use Flute\Admin\Packages\User\Support\UserRoleAssigner;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Services\GrantService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Revokes one user's role, with the audit entry and the Discord sync. */
final class RemoveRoleMemberAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $role = rep(Role::class)->findByPK((int) $ctx->input('id'));
        $user = rep(User::class)->findByPK((int) $ctx->input('user'));
        $assigner = new UserRoleAssigner();
        /** @var AdminAuthorization $gate */
        $gate = app(AdminAuthorization::class);
        /** @var GrantService $grants */
        $grants = app(GrantService::class);

        if (!$role instanceof Role || !$user instanceof User) {
            return ActionResult::make()->toast(__('admin-roles.messages.not_found'), 'error');
        }

        try {
            RoleRanks::write(
                [$role, $user],
                static fn(): bool => (
                    $assigner->canAssign($role) && $gate->allowsRecord($user, 'users.edit', 'admin.users')
                ),
                static fn() => $assigner->change($user, static fn() => $grants->revokeRole($user, $role)),
            );
        } catch (AccessDeniedHttpException) {
            return ActionResult::make()->toast(__('admin-users.roles.not_assignable'), 'error');
        }

        return ActionResult::make()
            ->toast(__('admin-users.roles.revoked', ['name' => $role->name]), 'success')
            ->replace('#role-members', RoleMembersRenderer::render($role))
            ->event('roles:members-changed', RoleMembersRenderer::counts($role))
            ->withDedicatedAudit();
    }
}
