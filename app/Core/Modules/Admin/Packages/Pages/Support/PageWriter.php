<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Support;

use Cycle\Database\Injection\Parameter;
use Flute\Admin\Packages\Pages\Services\AdminPagesService;
use Flute\Core\Authorization\PermissionRegistry;
use Flute\Core\Database\Entities\Page;
use Flute\Core\Database\Entities\Permission;

/**
 * Page write side: permission sync under the escalation guard (an actor grants only permissions they hold).
 */
final class PageWriter
{
    /**
     * Audience switches + permission set from one submitted form. Both switches
     * on would hide the page from everyone, so "logged-in only" wins.
     */
    public function applyAccess(Page $page, mixed $loggedIn, mixed $guests, mixed $permissions): void
    {
        $page->visibleOnlyForLoggedIn = (bool) $loggedIn;
        $page->visibleOnlyForGuests = (bool) $guests && !$page->visibleOnlyForLoggedIn;

        $this->syncPermissions($page, $this->normalizeNames($permissions));
    }

    /**
     * Sync a page's permission set, enforcing the per-permission escalation guard.
     *
     * Only existing permissions the actor holds are attached or removed; the rest are left as stored.
     *
     * @param list<string> $requestedNames
     */
    public function syncPermissions(Page $page, array $requestedNames): void
    {
        // A restriction the actor does not hold stays: dropping it would open the page past their own access.
        // One of a removed module is not in the picker, so it stays too.
        $registry = app(PermissionRegistry::class);
        $page->permissions = array_values(array_filter(
            $page->permissions,
            static fn(Permission $permission): bool => (
                !user()->can((string) $permission->name) || !$registry->has((string) $permission->name)
            ),
        ));

        $allowed = $this->filterEscalation($requestedNames);
        $permissions = $allowed === []
            ? []
            : Permission::query()->where('name', 'IN', new Parameter($allowed))->fetchAll();

        foreach ($permissions as $permission) {
            if (user()->can($permission->name)) {
                $page->addPermission($permission);
            }
        }

        $page->save();

        app(AdminPagesService::class)->invalidatePageCaches($page->route);
    }

    /**
     * Drop any requested permission the current actor does not personally hold.
     *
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
            if (user()->can($name)) {
                $allowed[] = $name;
            }
        }

        return array_values(array_unique($allowed));
    }

    /**
     * Normalise a raw permissions payload (array of scalars) into clean names.
     *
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
}
