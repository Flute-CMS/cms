<?php

declare(strict_types = 1);

namespace Flute\Core\Authorization\Contracts;

use Flute\Core\Database\Entities\User;

interface PolicySession
{
    public function getCurrentUser(): ?User;

    public function can(string $permission): bool;

    public function canEditUser(User $userToEdit): bool;

    public function getHighestPriority(): int;
}
