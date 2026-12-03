<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services\Fixtures;

use Flute\Core\Database\Entities\User;
use Flute\Core\Services\Concerns\UserService\HandlesAuthSession;

/** @internal Minimal host exposing HandlesAuthSession::checkPasswordFingerprint() for direct testing. */
final class FingerprintCheckHost
{
    use HandlesAuthSession;

    public function __construct(
        protected ?User $currentUser,
    ) {
    }

    public function check(): bool
    {
        return $this->checkPasswordFingerprint();
    }
}
