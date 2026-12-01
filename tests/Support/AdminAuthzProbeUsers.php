<?php

declare(strict_types = 1);

namespace Flute\Tests\Support;

use Flute\Core\Authorization\Contracts\GateSession;

/** UserService stand-in exposing the three methods AdminAuthorization consumes. */
final class AdminAuthzProbeUsers implements GateSession
{
    public function __construct(
        private bool $loggedIn = true,
        private bool $can = false,
        private bool $canOn = false,
    ) {
    }

    public function isLoggedIn(): bool
    {
        return $this->loggedIn;
    }

    public function can(string $permission): bool
    {
        return $this->can;
    }

    public function canOn(string $ability, object $record): bool
    {
        return $this->canOn;
    }
}
