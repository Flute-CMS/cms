<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Contracts;

use Flute\Core\Moderation\Values\InboxFilter;
use Flute\Core\Players\Actor;

/**
 * A {@see StaffListSource} whose page can be narrowed by the moderator — a period, a server,
 * a kind. The chosen values reach `page()` in `InboxQuery::$filters`, cut to what is declared here.
 */
interface FiltersStaffList
{
    /** @return list<InboxFilter> */
    public function filters(Actor $actor): array;
}
