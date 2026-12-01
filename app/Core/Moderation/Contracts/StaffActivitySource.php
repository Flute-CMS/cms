<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Contracts;

use Flute\Core\Moderation\Values\InboxPage;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Players\Actor;

/**
 * What a staff member did themselves — punishments issued and lifted, requests closed.
 * Registered with {@see \Flute\Core\Surfaces\Attributes\StaffActivity}; items are shown as
 * a read-only feed that links to the object.
 */
interface StaffActivitySource
{
    public function key(): string;

    public function label(): string;

    public function permission(): string;

    /** Only this actor's own records, newest first. */
    public function page(Actor $actor, InboxQuery $query): InboxPage;
}
