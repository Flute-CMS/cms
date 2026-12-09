<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Contracts;

use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\QuickAction;

/**
 * A button in the header of the staff workplace, for an action that starts without a record or a player
 * on screen. The button opens `QuickAction::$fragment` or follows `$url`; the core runs nothing itself.
 */
interface StaffDeskAction
{
    /** Null when this actor gets no button. */
    public function action(Actor $actor): ?QuickAction;
}
