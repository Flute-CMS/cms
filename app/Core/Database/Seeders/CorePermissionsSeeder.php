<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Seeders;

use Flute\Core\Authorization\PermissionRegistry;
use Flute\Core\Database\Entities\Permission;

/**
 * Upserts Permission rows from the PermissionRegistry catalog: the single write path for permission rows.
 */
final class CorePermissionsSeeder implements SeederInterface
{
    public function __construct(
        private readonly PermissionRegistry $registry,
    ) {
    }

    public function run(): void
    {
        $existing = [];
        foreach (Permission::findAll() as $permission) {
            $existing[$permission->name] = $permission;
        }

        foreach ($this->registry->all() as $declaration) {
            if ($declaration['orphaned']) {
                continue;
            }

            $permission = $existing[$declaration['name']] ?? null;

            if ($permission === null) {
                $permission = new Permission();
                $permission->name = $declaration['name'];
                $permission->desc = $declaration['desc'];
                transaction($permission)->run();

                continue;
            }

            if ($permission->desc !== $declaration['desc']) {
                $permission->desc = $declaration['desc'];
                transaction($permission)->run();
            }
        }
    }
}
