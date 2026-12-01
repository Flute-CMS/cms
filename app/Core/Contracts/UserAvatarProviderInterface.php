<?php

declare(strict_types = 1);

namespace Flute\Core\Contracts;

use Flute\Core\Database\Entities\User;

/**
 * Supplies an avatar for a user still on the default one (a game skin face, …).
 * Registered under `SurfaceKeys::USER_AVATAR`; the first non-null URL wins.
 * Called on every avatar render: answer from memory or cache, never do I/O.
 */
interface UserAvatarProviderInterface
{
    public function avatarUrl(User $user): ?string;
}
