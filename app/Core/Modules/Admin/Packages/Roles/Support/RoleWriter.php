<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Support;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Authorization\Actor;
use Flute\Core\Authorization\PermissionRegistry;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Services\NavbarService;
use Throwable;

/**
 * Enforces the per-permission escalation guard on every write and clears role-dependent caches (navbar visibility) after it.
 */
final class RoleWriter
{
    /**
     * Only permission names that (a) exist and (b) the current actor holds are
     * attached; everything else is dropped. Clears first so de-selection persists.
     *
     * @param list<string> $requestedNames
     */
    public function syncPermissions(Role $role, array $requestedNames): void
    {
        // Permissions the role holds but the actor lacks stay untouched: the actor cannot take them away either.
        $registry = app(PermissionRegistry::class);
        $kept = [];
        foreach ($role->permissions as $permission) {
            // Retired rows and those of a removed module are not in the editor, so a save must not read them as unticked.
            if (
                isset($permission->name)
                && (
                    !Actor::can((string) $permission->name)
                    || PermissionCatalogPresenter::isRetired((string) $permission->name)
                    || !$registry->has((string) $permission->name)
                )
            ) {
                $kept[] = $permission;
            }
        }

        $role->clearPermissions();
        foreach ($kept as $permission) {
            $role->addPermission($permission);
        }

        $allowed = $this->filterEscalation($requestedNames);
        if ($allowed === []) {
            return;
        }

        $permissions = Permission::query()->where('name', 'IN', new Parameter($allowed))->fetchAll();

        foreach ($permissions as $permission) {
            // Re-checked per row: the guard is cheap and keeps the invariant local to the attach point.
            if (Actor::can($permission->name)) {
                $role->addPermission($permission);
            }
        }
    }

    /**
     * @param list<string> $requestedNames
     * @return list<string>
     */
    public function filterEscalation(array $requestedNames): array
    {
        $allowed = [];
        foreach ($requestedNames as $name) {
            if (!is_string($name) || $name === '') {
                continue;
            }
            if (Actor::can($name)) {
                $allowed[] = $name;
            }
        }

        return array_values(array_unique($allowed));
    }

    /**
     * @return list<string>
     */
    public function normalizeNames(mixed $permissions): array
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

    public function discordAvailable(): bool
    {
        return $this->discordSocial() !== null;
    }

    public function discordRoleId(Role $role): ?string
    {
        $social = $this->discordSocial();
        if ($social === null) {
            return null;
        }

        $map = $social->getSettings()['roles_map'] ?? [];
        if (!is_array($map)) {
            return null;
        }

        $value = $map[$role->id] ?? null;

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    /**
     * Stored under the social's `keys.roles_map`; an empty id removes the mapping.
     */
    public function saveDiscordRoleId(Role $role, ?string $discordRoleId): void
    {
        $social = $this->discordSocial();
        if ($social === null) {
            return;
        }

        $settings = $social->settings;
        if (!isset($settings['keys']) || !is_array($settings['keys'])) {
            $settings['keys'] = [];
        }

        $map = isset($settings['keys']['roles_map']) && is_array($settings['keys']['roles_map'])
            ? $settings['keys']['roles_map']
            : [];

        $discordRoleId = $discordRoleId !== null ? trim($discordRoleId) : '';
        if ($discordRoleId === '') {
            unset($map[$role->id]);
        } else {
            $map[$role->id] = $discordRoleId;
        }

        $settings['keys']['roles_map'] = $map;
        $social->settings = $settings;
        $social->save();
    }

    public function discordSyncEnabled(): bool
    {
        return (bool) config('app.discord_link_roles');
    }

    public function setDiscordSyncEnabled(bool $enabled): void
    {
        $app = config('app', []);
        if (!is_array($app)) {
            $app = [];
        }

        $app['discord_link_roles'] = $enabled;
        config()->set('app', $app);
        config()->save();
    }

    private function discordSocial(): ?SocialNetwork
    {
        return SocialNetwork::findOne(['key' => 'Discord']);
    }

    /**
     * Fail-soft: a cache clearing failure never breaks the admin flow.
     */
    public function clearCaches(): void
    {
        try {
            cache()->deleteByTag(NavbarService::CACHE_TAG);
            cache()->deleteImmediately('flute.global.layout');
        } catch (Throwable $e) {
            logs()->warning($e);
        }
    }
}
