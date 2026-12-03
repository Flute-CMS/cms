<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Contracts;

use Flute\Core\Database\Entities\User;

/**
 * Who keeps warnings of staff members (a module with its own record of staff): a warning decided on a closed
 * staff period is handed here. Without one the warning stays only on the period's row.
 */
interface StaffWarner
{
    /**
     * Records the warning; the same `$origin` twice gives the same warning, never a second one.
     *
     * @return string the warning's reference in the keeper's records
     */
    public function warn(User $staff, string $reason, User $by, string $origin): string;
}
