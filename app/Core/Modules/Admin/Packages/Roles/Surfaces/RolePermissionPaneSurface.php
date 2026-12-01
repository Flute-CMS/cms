<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Surfaces;

use Flute\Admin\Packages\Roles\Support\PermissionCatalogPresenter;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Authorization\Perm;
use Flute\Core\Database\Entities\Role;

/**
 * Identity is the trusted query PK only; the SurfaceController's read-side IDOR gate runs before render.
 */
final class RolePermissionPaneSurface implements AdminSurface
{
    public const ID = 'roles.permission-pane';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        // Read tier: the rail loads this pane for anyone who may open the editor;
        // the write action below still demands the bare `admin.roles`.
        return $context->can(Perm::view('admin.roles'));
    }

    public function actions(PageContext $context): ActionRegistry
    {
        // Read-only host: the pane's form posts to the roles page actions, which carry the write gates.
        return new ActionRegistry();
    }

    public function resolveRecord(PageContext $context): ?object
    {
        $id = (int) $context->input('id');

        return $id > 0 ? Role::findByPK($id) : null;
    }

    public function recordAbility(): ?string
    {
        return 'roles.view';
    }

    public function recordFallbackPermission(): ?string
    {
        return Perm::view('admin.roles');
    }

    public function render(PageContext $context): ?string
    {
        $role = $this->resolveRecord($context);
        if (!$role instanceof Role) {
            return null;
        }

        return PermissionCatalogPresenter::renderPane($role, (string) $context->input('tab', 'permissions'));
    }
}
