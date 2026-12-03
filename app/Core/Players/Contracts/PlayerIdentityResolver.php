<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Contracts;

use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Players\Values\IdentityRef;

interface PlayerIdentityResolver
{
    public function supports(IdentityRef $ref): bool;

    public function resolve(IdentityRef $ref): ?PlayerIdentity;
}
