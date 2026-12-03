<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Contracts;

use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Values\CardLine;

interface UserCardLine
{
    /** A row of the user's mini profile and pop-up card; null when there is nothing to show. */
    public function provide(User $subject, ?User $viewer): ?CardLine;
}
