<?php

declare(strict_types = 1);

namespace Flute\Core\Services\Concerns\UserService;

use Flute\Core\Authorization\PermissionRegistry;
use Flute\Core\Authorization\RankRule;
use Flute\Core\Database\Entities\User;
use Flute\Core\Services\UserPermission;
use ReflectionProperty;
use Throwable;

trait HandlesUserPermissions
{
    use HandlesRecordAuthorization;

    /**
     * @var array<int, int>
     */
    protected array $targetPriorityCache = [];

    /** The second argument is a callback run on success, or a record for per-record (policy) authorization: `can('users.edit', $user)`. */
    public function can(UserPermission|string|array|User $permissions, callable|object|null $callback = null): bool
    {
        try {
            $record = null;

            if ($callback !== null && !is_callable($callback)) {
                $record = $callback;
                $callback = null;
            }

            $permissions = is_array($permissions) ? $permissions : [$permissions];

            foreach ($permissions as $permission) {
                $permissionName = $permission instanceof UserPermission ? $permission->value : $permission;

                if ($permissionName instanceof User) {
                    if (!$this->canEditUser($permissionName)) {
                        return false;
                    }
                } elseif ($record !== null) {
                    if (!$this->checkRecordPermission($permissionName, $record)) {
                        return false;
                    }
                } else {
                    if (!$this->checkUserPermission($permissionName)) {
                        return false;
                    }
                }
            }

            if ($callback) {
                try {
                    $callback();
                } catch (Throwable $callbackError) {
                    logs()->debug('Permission callback failed: ' . $callbackError->getMessage());
                }
            }

            return true;
        } catch (Throwable $e) {
            $this->handleAuthStateFailure('Permission check failed', $e);

            return false;
        }
    }

    /**
     * An empty list is true.
     *
     * @param array<int, UserPermission|string> $permissions
     */
    public function canAll(array $permissions): bool
    {
        if ($permissions === []) {
            return true;
        }

        return $this->can(array_values($permissions));
    }

    /**
     * An empty list is false; each entry goes through can(), so implies and admin.boss apply.
     *
     * @param array<int, UserPermission|string> $permissions
     */
    public function canAny(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->can($permission)) {
                return true;
            }
        }

        return false;
    }

    /** can() for a stored account that need not be the signed-in one (a queued run): own grants, implies, admin.boss; no records or callbacks. */
    public function userCan(User $user, UserPermission|string $permission): bool
    {
        $granted = [];

        try {
            foreach ($user->getPermissions() as $held) {
                $granted[$held->name] = true;
            }
        } catch (Throwable $e) {
            logs('database')->warning('Permission check failed: ' . $e->getMessage());

            return false;
        }

        $granted = $this->expandImpliedPermissions($granted);
        $name = $permission instanceof UserPermission ? $permission->value : $permission;

        return isset($granted[UserPermission::ADMIN_BOSS->value]) || isset($granted[$name]);
    }

    public function getHighestPriority(?User $user = null): int
    {
        try {
            $userToCheck = $user ?? $this->currentUser;

            if (!$userToCheck) {
                return 0;
            }

            if ($userToCheck === $this->currentUser && $this->highestPriority !== null) {
                return $this->highestPriority;
            }

            $userId = $userToCheck->id ?? null;

            if ($userId !== null && isset($this->targetPriorityCache[$userId])) {
                return $this->targetPriorityCache[$userId];
            }

            $highestPriority = 0;

            foreach ($userToCheck->roles as $role) {
                if ($role->priority > $highestPriority) {
                    $highestPriority = $role->priority;
                }
            }

            if ($userToCheck === $this->currentUser) {
                $this->highestPriority = $highestPriority;
            }

            if ($userId !== null) {
                $this->targetPriorityCache[$userId] = $highestPriority;
            }

            return $highestPriority;
        } catch (Throwable $e) {
            $this->handleAuthStateFailure('Highest role priority lookup failed', $e);

            return 0;
        }
    }

    /**
     * Reads the signed-in account's roles, rank and permissions again with locking reads, past this request's memo
     * and the roles the ORM loaded earlier. A write under the rank lock calls it after taking the lock, so it decides
     * on what was committed before, not on the account as the request started.
     */
    public function refreshAuthority(): void
    {
        if (!$this->currentUser) {
            return;
        }

        $roles = db()
            ->select('r.name', 'r.priority')
            ->from('user_roles AS ur')
            ->innerJoin('roles', 'r')
            ->on('r.id', 'ur.role_id')
            ->where('ur.user_id', $this->currentUser->id)
            ->forUpdate()
            ->fetchAll();
        $permissions = db()
            ->select('p.name')
            ->from('user_roles AS ur')
            ->innerJoin('role_permissions', 'rp')
            ->on('rp.role_id', 'ur.role_id')
            ->innerJoin('permissions', 'p')
            ->on('p.id', 'rp.permission_id')
            ->where('ur.user_id', $this->currentUser->id)
            ->forUpdate()
            ->fetchAll();

        $this->rolesCache = array_fill_keys(array_map('strval', array_column($roles, 'name')), true);
        $this->highestPriority = max([0, ...array_map('intval', array_column($roles, 'priority'))]);
        $this->permissionsCache = $this->expandImpliedPermissions(array_fill_keys(
            array_map('strval', array_column($permissions, 'name')),
            true,
        ));
        $this->targetPriorityCache = [];
    }

    /**
     * An account's rank as the table has it now, kept for this request's checks in place of the roles the ORM loaded
     * for it earlier: under the rank lock those may predate the writer the request waited for.
     */
    public function rereadPriority(int $userId): int
    {
        $ranks = db()
            ->select('r.priority')
            ->from('user_roles AS ur')
            ->innerJoin('roles', 'r')
            ->on('r.id', 'ur.role_id')
            ->where('ur.user_id', $userId)
            ->fetchAll();

        return $this->targetPriorityCache[$userId] = max([0, ...array_map('intval', array_column($ranks, 'priority'))]);
    }

    public function invalidatePriorityCache(?User $user = null): void
    {
        if ($user === null) {
            $this->targetPriorityCache = [];
            $this->highestPriority = null;

            return;
        }

        if (isset($user->id)) {
            unset($this->targetPriorityCache[$user->id]);
        }

        if ($user === $this->currentUser) {
            $this->highestPriority = null;
        }
    }

    public function canEditUser(User $userToEdit): bool
    {
        if (isset($this->currentUser->id, $userToEdit->id) && $this->currentUser->id === $userToEdit->id) {
            return true;
        }

        return RankRule::allows(
            $this->can(...),
            $this->getHighestPriority(),
            $this->getHighestPriority($userToEdit),
            array_map(static fn($held) => (string) $held->name, $userToEdit->getPermissions()),
        );
    }

    /**
     * @deprecated Use `can` instead
     */
    public function hasPermission(string $permission): bool
    {
        return $this->can($permission);
    }

    public function hasRole(string $role): bool
    {
        try {
            if (!$this->isLoggedIn()) {
                return false;
            }

            if ($this->rolesCache !== null) {
                return isset($this->rolesCache[$role]);
            }

            $this->rolesCache = [];

            foreach ($this->currentUser->roles as $userRole) {
                $this->rolesCache[$userRole->name] = true;
            }

            return isset($this->rolesCache[$role]);
        } catch (Throwable $e) {
            $this->handleAuthStateFailure('Role check failed', $e);

            return false;
        }
    }

    public function hasSocialNetwork(string $key): bool
    {
        try {
            if (!$this->isLoggedIn()) {
                return false;
            }

            return !empty($this->currentUser->getSocialNetwork($key));
        } catch (Throwable $e) {
            $this->handleAuthStateFailure('Social network check failed', $e);

            return false;
        }
    }

    protected function getPermissions(): array
    {
        if (!$this->currentUser) {
            return [];
        }

        if ($this->permissionsCache !== null) {
            return $this->permissionsCache;
        }

        $this->permissionsCache = [];

        // A player without roles has nothing to load: checking roles[0] alone re-read the account on every page.
        // The ORM leaves a relation it has not loaded as an uninitialised property.
        $firstRole = $this->currentUser->roles[0] ?? null;
        if ($firstRole !== null && !( new ReflectionProperty($firstRole, 'permissions') )->isInitialized($firstRole)) {
            $this->currentUser = $this->get($this->currentUser->id, true, ['roles', 'roles.permissions']);
        }

        foreach ($this->currentUser->getPermissions() as $permission) {
            $this->permissionsCache[$permission->name] = true;
        }

        $this->permissionsCache = $this->expandImpliedPermissions($this->permissionsCache);

        return $this->permissionsCache;
    }

    /**
     * @param array<string, true> $granted
     *
     * @return array<string, true>
     */
    protected function expandImpliedPermissions(array $granted): array
    {
        if ($granted === []) {
            return $granted;
        }

        $registry = $this->permissionRegistry();

        if ($registry === null) {
            return $granted;
        }

        try {
            foreach ($registry->resolveImplies(array_keys($granted)) as $name) {
                $granted[$name] = true;
            }
        } catch (Throwable) {
            return $granted;
        }

        return $granted;
    }

    protected function permissionRegistry(): ?PermissionRegistry
    {
        try {
            return app(PermissionRegistry::class);
        } catch (Throwable) {
            return null;
        }
    }

    protected function checkUserPermission(string $permission): bool
    {
        try {
            if (!$this->isLoggedIn()) {
                return false;
            }

            $permissions = $this->getPermissions();

            return isset($permissions[UserPermission::ADMIN_BOSS->value]) || isset($permissions[$permission]);
        } catch (Throwable $e) {
            if (!$this->permissionFailureLogged) {
                logs('database')->warning('Permission check failed: ' . $e->getMessage(), [
                    'permission' => $permission,
                ]);

                $this->permissionFailureLogged = true;
            }

            return false;
        }
    }

    protected function handleAuthStateFailure(string $message, Throwable $e): void
    {
        $this->currentUser = null;
        $this->permissionsCache = null;
        $this->rolesCache = null;
        $this->highestPriority = null;
        $this->targetPriorityCache = [];
        $this->triedToLogin = true;

        if ($this->authFailureLogged) {
            return;
        }

        logs('database')->warning($message . ': ' . $e->getMessage());
        $this->authFailureLogged = true;
    }
}
