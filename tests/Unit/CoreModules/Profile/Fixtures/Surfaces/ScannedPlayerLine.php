<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Profile\Fixtures\Surfaces;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Contracts\PlayerCardLine;
use Flute\Core\Players\Values\CardLine;
use Flute\Core\Surfaces\Attributes\PlayerCardLine as PlayerCardLineAttribute;

#[PlayerCardLineAttribute]
final class ScannedPlayerLine implements PlayerCardLine
{
    public function provide(Player $player, ?User $viewer): ?CardLine
    {
        return null;
    }
}
