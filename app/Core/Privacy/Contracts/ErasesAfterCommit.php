<?php

declare(strict_types = 1);

namespace Flute\Core\Privacy\Contracts;

use Flute\Core\Database\Entities\User;

/**
 * A personal-data contributor whose erasure also touches something the database cannot roll back
 * (files): `erase()` only marks it, this removes it once the erasure transaction has committed.
 * A throw is logged; the erasure stands.
 */
interface ErasesAfterCommit
{
    public function afterErase(User $user): void;
}
