<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Surfaces;

use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\Inbox;
use Flute\Core\Moderation\InboxTally;
use Flute\Core\Modules\Profile\Contracts\UserMenuItem;
use Flute\Core\Modules\Profile\Values\MenuItem;
use Flute\Core\Players\Actor;

/** "Staff workplace" in the account menu, for those the page opens for. */
final class StaffMenuItem implements UserMenuItem
{
    public function __construct(
        private readonly Inbox $inbox,
        private readonly InboxTally $tally,
    ) {
    }

    public function provide(User $user): ?MenuItem
    {
        $actor = Actor::fromUser($user);
        if (!$this->inbox->opensFor($actor)) {
            return null;
        }

        return new MenuItem('staff.title', '/staff', 'sl.linear.inbox', $this->tally->count($actor), 20);
    }
}
