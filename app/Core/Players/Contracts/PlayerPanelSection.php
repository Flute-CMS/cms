<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Contracts;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\PanelSection;

/**
 * A list about a player in the moderator's panel; the attribute's `permission` decides who sees it.
 */
interface PlayerPanelSection
{
    /** Null or no rows = nothing to show for this player. Loaded with the panel: keep it to one query. */
    public function provide(Player $player, Actor $viewer): ?PanelSection;
}
