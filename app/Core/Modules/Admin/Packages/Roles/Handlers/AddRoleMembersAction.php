<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Handlers;

use DateInterval;
use DateTimeImmutable;
use Flute\Admin\Packages\Roles\Support\RoleMembersRenderer;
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
 * Adds picked users to the role for a term or permanently. Users the actor may not edit are skipped and counted, not failed.
 * Each account is a write of its own: stored and announced before the next one starts, so an error stops the rest and keeps those.
 */
final class AddRoleMembersAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $role = rep(Role::class)->findByPK((int) $ctx->input('id'));
        $assigner = new UserRoleAssigner();

        if (!$role instanceof Role) {
            return ActionResult::make()->toast(__('admin-roles.messages.not_found'), 'error');
        }
        if (!$assigner->canAssign($role)) {
            return ActionResult::make()->toast(__('admin-users.roles.not_assignable'), 'error');
        }

        $raw = $ctx->input('users');
        $ids = [];
        foreach (is_array($raw) ? $raw : [] as $value) {
            if (is_scalar($value) && (int) $value > 0) {
                $ids[(int) $value] = (int) $value;
            }
        }
        if ($ids === []) {
            return ActionResult::make()->validationErrors(['users' => __('admin-roles.members.pick_someone')]);
        }

        $until = null;
        $term = (string) $ctx->input('term', 'forever');
        if ($term === 'custom') {
            try {
                $until = new DateTimeImmutable(trim((string) $ctx->input('until', '')));
            } catch (Throwable) {
                $until = null;
            }
            if ($until === null || $until <= new DateTimeImmutable()) {
                return ActionResult::make()->validationErrors(['until' => __('admin-users.roles.until_invalid')]);
            }
        } elseif (ctype_digit($term) && in_array($term, UserRolesPanel::TERMS, true)) {
            $until = new DateInterval('P' . (int) $term . 'D');
        }

        /** @var AdminAuthorization $gate */
        $gate = app(AdminAuthorization::class);
        /** @var GrantService $grants */
        $grants = app(GrantService::class);
        $done = 0;
        foreach ($ids as $id) {
            $user = rep(User::class)->findByPK($id);
            if (!$user instanceof User || $user->isTemporary()) {
                continue;
            }

            try {
                RoleRanks::write(
                    [$role, $user],
                    static fn(): bool => (
                        $assigner->canAssign($role) && $gate->allowsRecord($user, 'users.edit', 'admin.users')
                    ),
                    static fn() => $assigner->change($user, static fn() => $grants->grantRole($user, $role, $until)),
                );
            } catch (AccessDeniedHttpException) {
                continue;
            }

            $done++;
        }
        $skipped = count($ids) - $done;

        return ActionResult::make()
            ->toast(
                __('admin-roles.members.added', ['done' => $done, 'skipped' => $skipped]),
                $done > 0 ? 'success' : 'warning',
            )
            ->replace('#role-members', RoleMembersRenderer::render($role))
            ->event('roles:members-changed', RoleMembersRenderer::counts($role) + ['added' => true])
            ->withDedicatedAudit();
    }
}
