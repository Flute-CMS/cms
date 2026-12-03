<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Surfaces;

use Flute\Admin\Packages\User\Support\UserRoleAssigner;
use Flute\Admin\UI\Table\Column;
use Flute\Admin\UI\Table\Table;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserRole;

/**
 * A user's roles with their term and extend/revoke per row; grants go through GrantService.
 */
final class UserRolesPanel
{
    /** Term presets in days; 'forever' = permanent, 'custom' = the `until` date. */
    public const TERMS = ['forever', '1', '7', '30', 'custom'];

    public const EXTEND_DAYS = 30;

    public static function table(User $user): Table
    {
        $assigner = new UserRoleAssigner();
        $rows = [];

        foreach (UserRole::ofUser($user->id) as $grant) {
            $rows[] = [
                'id' => $grant->role->id,
                'userId' => $user->id,
                'name' => $grant->role->name,
                'expires' => $grant->expiresAt !== null
                    ? __('admin-users.roles.until', ['date' => $grant->expiresAt->format('d.m.Y H:i')])
                    : __('admin-users.roles.permanent'),
                'timed' => $grant->expiresAt !== null,
                'manageable' => $assigner->canAssign($grant->role),
                'priority' => $grant->role->priority,
            ];
        }

        usort($rows, static fn(array $a, array $b): int => $b['priority'] <=> $a['priority']);

        return Table::make('user-roles-table')
            ->rows($rows)
            ->total(count($rows))
            ->footer(false)
            ->columns([
                Column::make('name', 'admin-users.roles.role'),
                Column::make('expires', 'admin-users.roles.term')->width('220px'),
                Column::make('actions', 'admin-users.table.actions')
                    ->view('admin-users::cells.role-actions', ['extendDays' => self::EXTEND_DAYS])
                    ->align('right')
                    ->width('120px'),
            ])
            ->emptyText('admin-users.roles.empty')
            ->prop('emptyIcon', 'sl.linear.shield-user');
    }

    /** @return array<int, string> role id => name, only roles the actor may hand out */
    public static function assignableRoles(): array
    {
        $assigner = new UserRoleAssigner();
        $options = [];
        foreach (Role::findAll() as $role) {
            if ($assigner->canAssign($role)) {
                $options[(string) $role->id] = $role->name;
            }
        }

        return $options;
    }
}
