<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Contracts;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\FluteRequest;

interface PlayerQuickAction
{
    public function getAction(Player $player, Actor $actor): ?QuickAction;

    /** @return mixed Handler outcome applied by the card runtime (toast/redirect/refresh). */
    public function handle(Player $player, FluteRequest $request): mixed;
}
