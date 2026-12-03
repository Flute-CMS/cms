<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Contracts;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\PanelSection;

/**
 * A PlayerPanelSection that also reports only its length: name and count, without rows.
 */
interface CountsPanelSection
{
    /** The section with no rows and its whole length in `count`; null when it has nothing for this player. One query. */
    public function tally(Player $player, Actor $viewer): ?PanelSection;
}
