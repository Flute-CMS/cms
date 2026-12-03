<?php

declare(strict_types = 1);

namespace Flute\Core\Authorization\Contracts;

interface GateSession
{
    public function isLoggedIn(): bool;

    public function can(string $permission): bool;

    public function canOn(string $ability, object $record): bool;
}
