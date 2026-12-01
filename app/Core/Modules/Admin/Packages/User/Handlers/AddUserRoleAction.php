<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Handlers;

use DateInterval;
use DateTimeImmutable;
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
use Throwable;

/**
 * Gives a role permanently or for a term (preset days, or a custom until-date); re-adding re-times it.
 */
final class AddUserRoleAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $user = $id > 0 ? User::findByPK($id) : null;
        $roleId = (int) $ctx->input('role');
        $role = $roleId > 0 ? Role::findByPK($roleId) : null;
        $assigner = new UserRoleAssigner();

        if ($user === null) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        if ($role === null) {
            return ActionResult::make()->validationErrors(['role' => __('admin-users.roles.not_assignable')]);
        }

        $until = null;
        $term = (string) $ctx->input('term', 'forever');

        if ($term === 'custom') {
            $date = trim((string) $ctx->input('until', ''));
            try {
                $until = $date !== '' ? new DateTimeImmutable($date) : null;
            } catch (Throwable) {
                $until = null;
            }

            if ($until === null || $until <= new DateTimeImmutable()) {
                return ActionResult::make()->validationErrors(['until' => __('admin-users.roles.until_invalid')]);
            }
        } elseif (ctype_digit($term) && in_array($term, UserRolesPanel::TERMS, true)) {
            $until = new DateInterval('P' . (int) $term . 'D');
        }

        try {
            RoleRanks::write(
                [$role, $user],
                static fn(): bool => (
                    user()->can('admin.roles')
                    && $assigner->canAssign($role)
                    && app(AdminAuthorization::class)->allowsRecord($user, 'users.edit', 'admin.users')
                ),
                static fn() => $assigner->change($user, static fn() => app(GrantService::class)->grantRole(
                    $user,
                    $role,
                    $until,
                )),
            );
        } catch (AccessDeniedHttpException) {
            return ActionResult::make()->validationErrors(['role' => __('admin-users.roles.not_assignable')]);
        }

        return ActionResult::make()
            ->toast(__('admin-users.roles.added', ['name' => $role->name]), 'success')
            ->withDedicatedAudit();
    }
}
