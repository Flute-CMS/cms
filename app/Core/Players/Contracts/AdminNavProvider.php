<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Contracts;

use Flute\Core\Players\Values\NavContribution;

/**
 * Lets a module contribute nav items into core groups; register with #[\Flute\Core\Surfaces\Attributes\AdminNav].
 */
interface AdminNavProvider
{
    /** @return list<NavContribution> */
    public function navItems(): array;
}
