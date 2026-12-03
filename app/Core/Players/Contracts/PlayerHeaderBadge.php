<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Contracts;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Players\Values\Badge;

interface PlayerHeaderBadge
{
    public function provide(Player $player): ?Badge;
}
