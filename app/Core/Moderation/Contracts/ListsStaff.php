<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Contracts;

use Flute\Core\Players\Actor;

/**
 * A {@see TeamActivitySource} that can name every staff member it has records of.
 * Optional: without it the member filter offers those on the feed's first page.
 */
interface ListsStaff
{
    /** @return array<int, string> site account id => name */
    public function staff(Actor $viewer): array;
}
