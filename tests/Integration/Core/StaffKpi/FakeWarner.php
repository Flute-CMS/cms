<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\StaffKpi;

use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\Contracts\StaffWarner;

/** Keeps the warnings handed over, by origin, as a keeper of staff warnings would. */
final class FakeWarner implements StaffWarner
{
    /** @var array<string, array{staff: int, reason: string, by: int}> */
    public array $given = [];

    public function warn(User $staff, string $reason, User $by, string $origin): string
    {
        $this->given[$origin] ??= ['staff' => $staff->id, 'reason' => $reason, 'by' => $by->id];

        return 'fake:' . $origin;
    }
}
