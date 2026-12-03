<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Contracts;

use Flute\Core\Database\Entities\User;

/**
 * A {@see ReportableSubject} some of whose objects are not for every signed-in visitor (waiting for
 * approval, under a private page). Optional: without it anyone who knows an id may report it, and the
 * answer tells whether that id exists.
 */
interface ChecksVisibility
{
    public function visibleTo(User $viewer, string $id): bool;
}
