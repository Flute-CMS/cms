<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Handlers;

use Flute\Admin\Packages\Roles\Support\PermissionCatalogPresenter;
use Flute\Admin\Packages\Roles\Support\RoleAuditRecorder;
use Flute\Admin\Packages\Roles\Support\RoleRanks;
use Flute\Admin\Packages\Roles\Support\RoleWriter;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Support\PickerSources;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\Role;

/**
 * Saves the role editor in one form. RoleWriter::syncPermissions blocks granting what the actor lacks.
 */
final class UpdateRoleAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $role = rep(Role::class)->findByPK((int) $ctx->input('id'));

        if (!$role instanceof Role) {
            return ActionResult::make()->toast(__('admin-roles.messages.not_found'), 'error');
        }

        $name = trim((string) $ctx->input('name', ''));
        if ($name === '' || mb_strlen($name) > 255) {
            return ActionResult::make()->validationErrors(['name' => __('admin-roles.validation.name_required')]);
        }

        $clash = Role::query()->where('name', $name)->where('id', '!=', $role->id)->count();
        if ($clash > 0) {
            return ActionResult::make()->validationErrors(['name' => __('admin-roles.validation.name_taken')]);
        }

        $writer = new RoleWriter();
        $recorder = new RoleAuditRecorder();
        $before = $recorder->permissionNames($role);
        $nameBefore = (string) $role->name;

        RoleRanks::write(
            [$role],
            static fn(): bool => app(AdminAuthorization::class)->allowsRecord($role, 'roles.update', 'admin.roles'),
            function () use ($ctx, $role, $name, $writer): void {
                $role->name = $name;
                $role->icon = $this->nullableString($ctx->input('icon'));
                $role->color = PickerSources::color($this->nullableString($ctx->input('color')));
                $role->showIcon = filter_var($ctx->input('show_icon'), FILTER_VALIDATE_BOOLEAN);

                // Sentinel marks a posted permission set; without it (read-only pane, old client) permissions are left alone.
                if ($ctx->input('permissions__present') !== null) {
                    $names = $writer->normalizeNames($ctx->input('permissions', []));
                    // The only full-access role keeps it whatever is posted: dropping it would lock every admin out.
                    if (PermissionCatalogPresenter::flags($role)['lastOwner']) {
                        $names[] = PermissionCatalogPresenter::BOSS;
                    }
                    $writer->syncPermissions($role, array_values(array_unique($names)));
                }

                $role->save();
            },
        );

        if ($writer->discordAvailable() && $ctx->input('discord_role_id') !== null) {
            $writer->saveDiscordRoleId($role, $this->nullableString($ctx->input('discord_role_id')));
        }

        $after = $recorder->permissionNames($role);
        // Only what changed, so the journal reads as a diff and the old name still identifies a renamed role.
        $recorder->record(
            $role,
            'authz.role_updated',
            array_filter(
                [
                    'name' => $role->name,
                    'name_before' => $nameBefore !== $role->name ? $nameBefore : null,
                    'permissions_added' => array_values(array_diff($after, $before)),
                    'permissions_removed' => array_values(array_diff($before, $after)),
                ],
                static fn(mixed $value): bool => $value !== null && $value !== [],
            ),
        );

        return ActionResult::make()
            ->toast(__('admin-roles.messages.updated'), 'success')
            ->markClean('roles-role-form')
            // Fragment GET reuses the page URL, which already carries `tab`, so the admin stays on it.
            ->reload('roles-editor-body', ['role' => $role->id])
            ->withDedicatedAudit();
    }

    private function nullableString(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }
}
