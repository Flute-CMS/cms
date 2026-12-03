<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Contracts;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Values\MenuItem;

interface UserMenuItem
{
    /** Runs on every page of a signed-in user: answer from memory or cache. */
    public function provide(User $user): ?MenuItem;
}
