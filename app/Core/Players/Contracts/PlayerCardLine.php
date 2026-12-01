<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Contracts;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Values\CardLine;

interface PlayerCardLine
{
    public function provide(Player $player, ?User $viewer): ?CardLine;
}
