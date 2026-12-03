<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Handlers;

use Flute\Admin\Packages\Roles\Support\PermissionCatalogPresenter;
use Flute\Admin\Packages\Roles\Support\RoleAuditRecorder;
use Flute\Admin\Packages\Roles\Support\RoleRanks;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\Role;

/**
 * The descriptor's record guard refuses early; the same rule is asked again under the rank lock.
 */
final class DeleteRoleAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $role = rep(Role::class)->findByPK((int) $ctx->input('id'));

        if (!$role instanceof Role) {
            return ActionResult::make()->toast(__('admin-roles.messages.not_found'), 'error');
        }

        // Registration and last full-access roles must not be deleted; the editor disables it, this enforces it.
        $flags = PermissionCatalogPresenter::flags($role);
        if ($flags['default'] || $flags['lastOwner']) {
            return ActionResult::make()->toast(
                __($flags['default'] ? 'admin-roles.protect.default' : 'admin-roles.protect.last_owner'),
                'error',
            );
        }

        $recorder = new RoleAuditRecorder();
        $roleId = $role->id;
        $payload = [
            'name' => $role->name,
            'permissions' => $recorder->permissionNames($role),
            'priority' => $role->priority,
        ];

        // ActiveRecord::delete() returns false instead of throwing: check it, or the audit log records a deletion that did not happen.
        $deleted = RoleRanks::write(
            [$role],
            static fn(): bool => app(AdminAuthorization::class)->allowsRecord($role, 'roles.delete', 'admin.roles'),
            static fn(): bool => $role->delete(),
        );
        if (!$deleted) {
            return ActionResult::make()->toast(__('def.action_failed'), 'error');
        }

        $recorder->record(null, 'authz.role_deleted', $payload, $roleId);

        return ActionResult::make()
            ->toast(__('admin-roles.messages.deleted'), 'success')
            ->location((string) url('/admin/roles'))
            ->withDedicatedAudit();
    }
}
