<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Contracts;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Values\Decoration;

interface NameDecoration
{
    /**
     * Loads what provide() needs for these ids; called once per batch of users before their names render.
     *
     * @param list<int> $userIds
     */
    public function preload(array $userIds): void;

    /** No I/O here — answer from what preload() loaded. */
    public function provide(User $user): ?Decoration;
}
