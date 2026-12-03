<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Contracts;

use Flute\Core\Database\Entities\Player;

/**
 * Optional on a profile tab or overview card: content for a player without a site account.
 */
interface PlayerScoped
{
    /** Rendered HTML, public data only; null when there is nothing for this player. */
    public function forPlayer(Player $player): ?string;
}
