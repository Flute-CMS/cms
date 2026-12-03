<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Authorization\Fixtures;

use Flute\Core\Authorization\Contracts\GateSession;
use Flute\Core\Authorization\Contracts\PolicySession;
use Flute\Core\Authorization\PolicyRegistry;
use Flute\Core\Database\Entities\User;
use Flute\Core\Services\Concerns\UserService\HandlesUserPermissions;

final class FakePermissionService implements GateSession, PolicySession
{
    use HandlesUserPermissions;

    protected ?User $currentUser;
    protected ?PolicyRegistry $registry;
    protected ?array $permissionsCache = null;
    protected ?array $rolesCache = null;
    protected ?int $highestPriority = null;
    protected bool $permissionFailureLogged = false;
    protected bool $authFailureLogged = false;
    protected bool $triedToLogin = false;

    public function __construct(?User $currentUser, ?PolicyRegistry $registry = null)
    {
        $this->currentUser = $currentUser;
        $this->registry = $registry;
    }

    public function isLoggedIn(): bool
    {
        return $this->currentUser !== null;
    }

    public function getCurrentUser(): ?User
    {
        return $this->currentUser;
    }

    public function get(int $id, bool $fresh = false, array $with = []): ?User
    {
        return $this->currentUser;
    }

    protected function policyRegistry(): ?PolicyRegistry
    {
        return $this->registry;
    }
}
