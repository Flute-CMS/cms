<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Support;

use Flute\Admin\Support\AdminEntityRepository;
use Flute\Core\Authorization\Actor;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserRole;
use Flute\Core\Enums\RoleChangeCause;
use Flute\Core\Events\UserRolesChangedEvent;
use Flute\Core\Services\AuditLogService;
use Throwable;

/**
 * Applies a role selection: priority boundary, audit hook, and UserRolesChangedEvent (which syncs Discord roles).
 */
class UserRoleAssigner
{
    public function __construct(
        private ?AdminEntityRepository $repository = null,
    ) {
    }

    /** @param array<int|string> $roleIds */
    public function handleRoles(User $user, array $roleIds): void
    {
        $currentRoles = $user->roles;

        // Snapshot before mutating, so the audit hook can diff added and removed roles.
        $rolesBefore = $this->roleSnapshot($currentRoles);
        $priorityBefore = $this->priorityFromRoles($currentRoles);
        $idsBefore = $this->roleIds($currentRoles);

        $hasBossAccess = user()->can('admin.boss');

        $user->clearRoles();

        if ($hasBossAccess) {
            $selectedRoles = array_filter($this->allRoles(), static fn($role) => in_array(
                $role->id,
                array_map('intval', $roleIds),
                true,
            ));

            foreach ($selectedRoles as $role) {
                $user->addRole($role);
            }
        } else {
            foreach ($currentRoles as $role) {
                if (!$this->canAssign($role)) {
                    $user->addRole($role);
                }
            }

            if (!empty($roleIds)) {
                $allowedRoles = array_filter(
                    $this->allRoles(),
                    fn($role) => in_array($role->id, array_map('intval', $roleIds), true) && $this->canAssign($role),
                );

                foreach ($allowedRoles as $role) {
                    $user->addRole($role);
                }
            }
        }

        $user->saveOrFail();

        // Roles changed -> the per-request priority memo for this user is stale;
        // later checks in the same request must see new roles.
        user()->invalidatePriorityCache($user);

        $this->auditRoleChange($user, $rolesBefore, $priorityBefore);

        $idsAfter = $this->roleIds($user->roles);
        UserRolesChangedEvent::announce(
            $user,
            array_values(array_diff($idsAfter, $idsBefore)),
            array_values(array_diff($idsBefore, $idsAfter)),
            RoleChangeCause::Admin,
        );
    }

    /**
     * Actor may grant or revoke a role: admin.boss always; others only roles below their priority that they fully hold.
     * Priority is not a proxy for permission power.
     *
     * @phpstan-impure the answer follows the stored ranks: asked again under the rank lock it may differ
     */
    public function canAssign(Role $role): bool
    {
        return Actor::mayManageRole($role);
    }

    /**
     * One role granted, extended or revoked via GrantService, which announces the change itself.
     * The caller checks {@see canAssign()} first.
     */
    public function change(User $user, callable $mutation): void
    {
        $before = $this->currentRoles($user);
        $rolesBefore = $this->roleSnapshot($before);
        $priorityBefore = $this->priorityFromRoles($before);

        $mutation();

        // GrantService writes the pivot directly, so $user->roles is stale here;
        // never assign it back — a later cascade save would re-insert the pivot.
        $this->auditRoleChange($user, $rolesBefore, $priorityBefore, $this->currentRoles($user));
    }

    /** @return list<Role> straight from the pivot, not the (possibly stale) relation */
    private function currentRoles(User $user): array
    {
        $roles = [];
        foreach (UserRole::ofUser($user->id) as $row) {
            $roles[] = $row->role;
        }

        return $roles;
    }

    /**
     * Strictly additive and fail-soft: a hook failure never alters the committed role mutation.
     *
     * @param array<string,string> $rolesBefore {@see roleSnapshot()} pre-mutation
     * @param list<Role>|null   $current     post-mutation roles; defaults to $user->roles
     */
    public function auditRoleChange(User $user, array $rolesBefore, int $priorityBefore, ?array $current = null): void
    {
        try {
            $current ??= $user->roles;
            $rolesAfter = $this->roleSnapshot($current);
            $priorityAfter = $this->priorityFromRoles($current);

            $added = array_values(array_diff_key($rolesAfter, $rolesBefore));
            $removed = array_values(array_diff_key($rolesBefore, $rolesAfter));

            // Nothing actually moved the boundary -> no audit noise.
            if ($added === [] && $removed === [] && $priorityBefore === $priorityAfter) {
                return;
            }

            app(AuditLogService::class)->record('authz.user_roles_changed', 'user', $user->id ?? null, [
                'added' => $added,
                'removed' => $removed,
                'priority' => $priorityAfter,
                'priority_before' => $priorityBefore,
            ]);
        } catch (Throwable $e) {
            logs('security')->warning('authz.user_roles_changed audit hook failed: ' . $e->getMessage());
        }
    }

    /**
     * @param iterable<object> $roles
     *
     * @return array<string,string> role key => role name
     */
    public function roleSnapshot(iterable $roles): array
    {
        $snapshot = [];
        foreach ($roles as $role) {
            $name = isset($role->name) ? (string) $role->name : '';
            $id = isset($role->id) ? (int) $role->id : null;

            // Key by id; a freshly attached role may not have one yet, so fall back to name.
            $key = $id !== null ? 'id:' . $id : 'name:' . $name;
            $snapshot[$key] = $name;
        }

        return $snapshot;
    }

    /**
     * @param iterable<object> $roles
     *
     * @return list<int>
     */
    private function roleIds(iterable $roles): array
    {
        $ids = [];
        foreach ($roles as $role) {
            if (isset($role->id)) {
                $ids[] = (int) $role->id;
            }
        }

        return $ids;
    }

    /**
     * @param iterable<object> $roles
     */
    public function priorityFromRoles(iterable $roles): int
    {
        $highest = 0;
        foreach ($roles as $role) {
            $priority = (int) ( $role->priority ?? 0 );
            if ($priority > $highest) {
                $highest = $priority;
            }
        }

        return $highest;
    }

    /**
     * @return array<int,Role>
     */
    private function allRoles(): array
    {
        return $this->repository()->all(Role::class);
    }

    private function repository(): AdminEntityRepository
    {
        return $this->repository ??= new AdminEntityRepository();
    }
}
