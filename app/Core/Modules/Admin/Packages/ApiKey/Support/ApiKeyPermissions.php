<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey\Support;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Authorization\PermissionRegistry;
use Flute\Core\Database\Entities\ApiKey;
use Flute\Core\Database\Entities\Permission;

/**
 * Grant-only permission helpers: the option map of abilities the actor holds, normalisation, and sync onto a key.
 */
final class ApiKeyPermissions
{
    /**
     * @return list<string>
     */
    public static function normalize(mixed $permissions): array
    {
        if (!is_array($permissions)) {
            return [];
        }

        $normalized = [];
        foreach ($permissions as $permission) {
            if (!is_scalar($permission)) {
                continue;
            }

            $permission = trim((string) $permission);
            if ($permission === '' || mb_strlen($permission, 'UTF-8') > 255) {
                continue;
            }

            $normalized[] = $permission;
        }

        return array_values(array_unique($normalized));
    }

    /**
     * Replace the key's permissions with the grantable subset of $names.
     *
     * Mirrors the legacy guard: only permissions the actor can grant are attached, so a crafted payload cannot escalate.
     *
     * @param list<string> $names
     */
    public static function sync(ApiKey $apiKey, array $names): void
    {
        // A permission of a removed module is not in the picker, so the key keeps it for when the module returns.
        $registry = app(PermissionRegistry::class);
        $apiKey->permissions = array_values(array_filter(
            $apiKey->permissions,
            static fn(Permission $permission): bool => !$registry->has((string) $permission->name),
        ));

        if ($names === []) {
            return;
        }

        $permissions = Permission::query()->where('name', 'in', new Parameter($names))->fetchAll();

        foreach ($permissions as $permission) {
            if (user()->can($permission->name)) {
                $apiKey->addPermission($permission);
            }
        }
    }

    /**
     * @return list<string> permission names currently attached to the key
     */
    public static function selected(ApiKey $apiKey): array
    {
        $names = [];
        foreach ($apiKey->permissions as $permission) {
            if (isset($permission->name)) {
                $names[] = (string) $permission->name;
            }
        }

        return array_values(array_unique($names));
    }
}
