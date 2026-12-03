<?php

declare(strict_types = 1);

namespace Flute\Core\SystemHealth\Checks;

use Flute\Core\Authorization\PermissionRegistry;
use Flute\Core\Database\Entities\Permission;
use Throwable;

final class PermissionRowsCheck
{
    public function run(): void
    {
        try {
            $existing = [];
            foreach (Permission::findAll() as $permission) {
                $existing[$permission->name] = true;
            }

            $missing = [];
            foreach (app(PermissionRegistry::class)->all() as $declaration) {
                if (!$declaration['orphaned'] && !isset($existing[$declaration['name']])) {
                    $missing[] = $declaration['name'];
                }
            }

            if ($missing !== []) {
                logs('database')->warning(
                    'System health: permission rows missing for: '
                    . implode(', ', $missing)
                    . '. Run `php flute db:seed`.',
                );
            }
        } catch (Throwable $e) {
            logs('database')->debug('PermissionRowsCheck skipped: ' . $e->getMessage());
        }
    }
}
