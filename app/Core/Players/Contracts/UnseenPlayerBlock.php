<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Contracts;

use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Values\IdentityRef;

/**
 * A block on the "not here yet" page of `/players/{type}/{value}`: what a module knows about a
 * game identity that has no player on the site. The page stores nothing, so neither may the block.
 */
interface UnseenPlayerBlock
{
    /** Rendered HTML of public data, or null when there is nothing for this identity. */
    public function provide(IdentityRef $identity, ?User $viewer): ?string;
}
