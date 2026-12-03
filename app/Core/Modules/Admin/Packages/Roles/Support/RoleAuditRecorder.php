<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Support;

use Flute\Core\Database\Entities\Role;
use Flute\Core\Services\AuditLogService;
use Throwable;

/**
 * Fail-soft and additive: never alters the committed mutation.
 */
class RoleAuditRecorder
{
    /**
     * @param array<string,mixed> $payload
     */
    public function record(?Role $role, string $action, array $payload, ?int $roleId = null): void
    {
        try {
            app(AuditLogService::class)->record($action, 'role', $roleId ?? $role->id ?? null, $payload);
        } catch (Throwable $e) {
            logs('security')->warning($action . ' audit hook failed: ' . $e->getMessage());
        }
    }

    /**
     * @return array<int,string> sorted permission names of the role
     */
    public function permissionNames(Role $role): array
    {
        $names = [];
        foreach ($role->permissions as $permission) {
            if (isset($permission->name)) {
                $names[] = (string) $permission->name;
            }
        }

        sort($names);

        return $names;
    }
}
