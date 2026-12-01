<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Contracts;

use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Values\Badge;

interface ServerHeaderBadge
{
    public function provide(Server $server): ?Badge;
}
