<?php

declare(strict_types = 1);

namespace Flute\Core\Services\Concerns\UserService;

use Flute\Core\Database\Entities\User;
use Flute\Core\Events\UserChangedEvent;
use Throwable;

trait HandlesUserLookup
{
    public function getByRoute(string $route, bool $force = false): ?User
    {
        // Prefixed: a numeric uri must not read or overwrite the entry of the user with that id.
        $key = 'uri:' . $route;
        if (isset($this->usersCache[$key]) && !$force) {
            return $this->usersCache[$key];
        }

        $user = User::query()->where(['uri' => $route])->load('blocksReceived')->fetchOne();

        if ($user) {
            $this->usersCache[$user->id] = $user;
            $this->usersCache[$key] = $user;
        }

        return $this->usersCache[$key] ?? null;
    }

    public function get(
        int $userId,
        bool $force = false,
        array $with = ['roles', 'roles.permissions', 'blocksReceived'],
    ): ?User {
        // A miss is remembered too: several parts of a page ask for the same absent account.
        if (array_key_exists($userId, $this->usersCache) && !$force) {
            return $this->usersCache[$userId];
        }

        $query = User::query();

        if (!empty($with)) {
            $query->load($with);
        }

        $user = $query->where(['id' => $userId])->fetchOne();

        return $this->usersCache[$userId] = $user instanceof User ? $user : null;
    }

    /**
     * The account as this request already knows it, else one read without relations. For code that
     * needs the row itself (a name, a link) and may run many times on a page.
     */
    public function find(int $userId): ?User
    {
        foreach ([$this->usersCache, $this->plainUsers] as $known) {
            if (array_key_exists($userId, $known)) {
                return $known[$userId];
            }
        }

        return $this->plainUsers[$userId] = User::findByPK($userId);
    }

    public function getCurrentUser(): ?User
    {
        try {
            if (!$this->currentUser) {
                $this->authSession();
            }
        } catch (Throwable $e) {
            $this->handleAuthStateFailure('Current user restore failed', $e);

            return null;
        }

        return $this->currentUser;
    }

    /**
     * @param bool $announce false = acting as the account for one call (a bot command): nothing about the
     *                       account changed, so no `UserChangedEvent` and no `user.updated` webhook
     */
    public function setCurrentUser(User $user, bool $announce = true): self
    {
        // Switching identity (bearer tokens act as their owner) must not keep
        // the previous user's resolved permissions.
        if (!isset($this->currentUser->id, $user->id) || $this->currentUser->id !== $user->id) {
            $this->permissionsCache = null;
            $this->rolesCache = null;
            $this->highestPriority = null;
            $this->targetPriorityCache = [];
        }

        $this->currentUser = $user;

        if ($announce) {
            events()->dispatch(new UserChangedEvent($user), UserChangedEvent::NAME);
        }

        return $this;
    }

    public function isLoggedIn(): bool
    {
        try {
            if (!$this->currentUser) {
                $this->authSession();
            }
        } catch (Throwable $e) {
            $this->handleAuthStateFailure('Login state restore failed', $e);

            return false;
        }

        return $this->currentUser !== null;
    }

    public function clearCurrentUser(): void
    {
        $this->currentUser = null;
        $this->permissionsCache = null;
        $this->rolesCache = null;
        $this->highestPriority = null;
        $this->triedToLogin = false;
        $this->authFailureLogged = false;
        $this->permissionFailureLogged = false;
    }
}
