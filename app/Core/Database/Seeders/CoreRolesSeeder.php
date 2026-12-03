<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Seeders;

use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;

/**
 * Gives a site with no roles the two defaults. Runs again on every update, so once any role exists it does
 * nothing: a renamed or deleted default stays as the admin left it, and no fresh `admin.boss` role appears.
 */
final class CoreRolesSeeder implements SeederInterface
{
    public function run(): void
    {
        if (Role::query()->count() > 0) {
            return;
        }

        // Both or neither: a half-seeded table would never get the other role.
        db()->transaction(static function (): void {
            $admin = new Role();
            $admin->name = 'admin';
            $admin->priority = 2;
            $admin->color = '#BAFF68';
            if ($permission = Permission::findOne(['name' => 'admin.boss'])) {
                $admin->addPermission($permission);
            }
            $admin->saveOrFail();

            $user = new Role();
            $user->name = 'user';
            $user->priority = 1;
            $user->saveOrFail();
        });
    }
}
