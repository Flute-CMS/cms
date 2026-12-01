<?php

declare(strict_types = 1);

namespace Flute\Core\Authorization\Policies;

use Flute\Core\Authorization\Contracts\PolicySession;
use Flute\Core\Database\Entities\User;

/**
 * Per-record policy for User entities.
 *
 * Delegates each decision to UserService::canEditUser(), which holds the strict peer-priority rules.
 */
class UserPolicy
{
    public function __construct(
        protected readonly PolicySession $users,
    ) {
    }

    public function edit(User $actor, object $record): bool
    {
        return $this->canMutate($actor, $record);
    }

    public function delete(User $actor, object $record): bool
    {
        return $this->canMutate($actor, $record);
    }

    protected function canMutate(User $actor, object $record): bool
    {
        if (!$record instanceof User) {
            return false;
        }

        // Fail closed when the given actor is not the session the delegate
        // evaluates against (canEditUser compares to the current user).
        if (!$this->actorIsCurrentUser($actor)) {
            return false;
        }

        return $this->users->canEditUser($record);
    }

    protected function actorIsCurrentUser(User $actor): bool
    {
        $currentUser = $this->users->getCurrentUser();

        return $currentUser !== null && isset($actor->id, $currentUser->id) && $actor->id === $currentUser->id;
    }
}
