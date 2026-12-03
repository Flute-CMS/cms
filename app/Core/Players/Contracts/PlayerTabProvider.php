<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Contracts;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Players\Values\PlayerTab;

interface PlayerTabProvider
{
    public function getTab(Player $player): ?PlayerTab;

    /** @return mixed A server view (or renderable descriptor) for the tab body. */
    public function render(Player $player): mixed;
}
