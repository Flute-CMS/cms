<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Contracts;

use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Players\Values\IdentityRef;

/**
 * Optional second half of {@see PlayerIdentityResolver}: a list (a server window, a top) is resolved in one call
 * instead of one resolve() per player. Only refs the resolver supports() are passed.
 */
interface ResolvesInBatch
{
    /**
     * @param array<array-key, IdentityRef> $refs
     * @return array<array-key, ?PlayerIdentity> by the same keys; a missing key counts as not found
     */
    public function resolveMany(array $refs): array;
}
