<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Contracts;

use Flute\Core\Moderation\Values\InboxPage;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Players\Actor;

/**
 * A {@see StaffActivitySource} that can also show what every staff member did, for those
 * who oversee the team. Optional: without it the source stays out of the "Whole team" view.
 * The core opens that view only to holders of `moderation.team` and of the source's own permission.
 */
interface TeamActivitySource
{
    /**
     * Records of the whole team, newest first; `$staffUserId` narrows them to one member.
     * Set {@see \Flute\Core\Moderation\Values\InboxItem::$staffId} so the core shows who did it.
     */
    public function teamPage(Actor $viewer, InboxQuery $query, ?int $staffUserId = null): InboxPage;
}
