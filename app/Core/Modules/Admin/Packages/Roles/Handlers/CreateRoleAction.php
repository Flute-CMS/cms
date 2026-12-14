<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Handlers;

use Flute\Admin\Packages\Roles\Support\PermissionCatalogPresenter;
use Flute\Admin\Packages\Roles\Support\RoleAuditRecorder;
use Flute\Admin\Packages\Roles\Support\RolePresets;
use Flute\Admin\Packages\Roles\Support\RoleRanks;
use Flute\Admin\Packages\Roles\Support\RoleWriter;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\PermissionRegistry;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;

/**
 * Creates the role under the name asked and with the permissions of the base picked, ranked just above the default
 * role so its holders outrank ordinary players without tying any existing role. RoleWriter grants only what the
 * actor holds.
 */
final class CreateRoleAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $name = trim((string) $ctx->input('name', ''));
        if ($name === '' || mb_strlen($name) > 255) {
            return ActionResult::make()->validationErrors(['name' => __('admin-roles.validation.name_required')]);
        }
        if (Role::query()->where('name', $name)->count() > 0) {
            return ActionResult::make()->validationErrors(['name' => __('admin-roles.validation.name_taken')]);
        }

        $registry = app(PermissionRegistry::class);
        $catalog = [];
        foreach (Permission::query()->fetchAll() as $permission) {
            $name = (string) $permission->name;
            if ($registry->has($name) && !PermissionCatalogPresenter::isRetired($name)) {
                $catalog[] = $name;
            }
        }
        $granted = RolePresets::resolve((string) $ctx->input('preset', ''), $catalog);

        $role = new Role();
        $role->name = $name;
        db()->transaction(static function () use ($role, $granted): void {
            $role->priority = RoleRanks::place();
            ( new RoleWriter() )->syncPermissions($role, $granted);
            $role->saveOrFail();
        });

        $recorder = new RoleAuditRecorder();
        $recorder->record($role, 'authz.role_created', [
            'name' => $role->name,
            'permissions' => $recorder->permissionNames($role),
        ]);
        ( new RoleWriter() )->clearCaches();
        \Flute\Core\Support\UserData::changedAll();

        return ActionResult::make()
            ->toast(__('admin-roles.messages.created'), 'success')
            ->location((string) url('/admin/roles?role=' . $role->id . '&tab=permissions'))
            ->withDedicatedAudit();
    }
}
